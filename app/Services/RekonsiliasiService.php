<?php

namespace App\Services;

use App\Models\AkunKas;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\Rekonsiliasi;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Mencocokkan pembukuan dengan rekening koran.
 *
 * Cara hitungnya satu kalimat: saldo menurut bank sama dengan saldo menurut
 * buku besar, dikurangi mutasi yang sudah kita catat tetapi belum sampai ke
 * bank.
 *
 *     saldo buku besar
 *   − mutasi yang belum muncul di rekening koran
 *   = saldo yang seharusnya tertulis di rekening koran
 *
 * Bila hasilnya tidak sama dengan saldo yang benar-benar tertulis di sana,
 * selisihnya hampir selalu berarti ada mutasi bank yang belum dicatat — biaya
 * administrasi, bunga, pajak bunga. Itu temuan, dan memang itulah gunanya
 * rekonsiliasi: menemukannya sebelum selisihnya menumpuk berbulan-bulan.
 *
 * Rekonsiliasi yang sudah dinyatakan selesai mengunci baris jurnalnya. Jurnal
 * yang barisnya terkunci tidak bisa dibatalkan tanpa membuka rekonsiliasinya
 * lebih dahulu — kalau bisa, saldo yang dahulu sudah dibuktikan cocok dengan
 * bank akan berubah tanpa jejak.
 */
class RekonsiliasiService
{
    public function __construct(
        private BukuBesarService $bukuBesar,
        private PencatatAktivitas $pencatat,
    ) {}

    public function mulai(AkunKas $kas, string $tanggal, float $saldoKoran): Rekonsiliasi
    {
        $berjalan = Rekonsiliasi::where('akun_kas_id', $kas->id)
            ->where('status', Rekonsiliasi::DRAF)
            ->first();

        if ($berjalan) {
            throw new GalatPembukuan(
                "Masih ada rekonsiliasi {$kas->nama} yang belum diselesaikan, bertanggal "
                .tanggal($berjalan->tanggal).'. Selesaikan atau hapus dahulu yang itu.'
            );
        }

        $terakhir = $this->terakhirSelesai($kas);

        if ($terakhir && Carbon::parse($tanggal)->lte($terakhir->tanggal)) {
            throw new GalatPembukuan(
                "{$kas->nama} sudah direkonsiliasi sampai ".tanggal($terakhir->tanggal)
                .'. Pilihlah tanggal sesudahnya.'
            );
        }

        $rekonsiliasi = Rekonsiliasi::create([
            'akun_kas_id' => $kas->id,
            'tanggal' => Carbon::parse($tanggal)->toDateString(),
            'saldo_koran' => round($saldoKoran, 2),
            'status' => Rekonsiliasi::DRAF,
            'dibuat_oleh' => Auth::id(),
        ]);

        $this->pencatat->catat(
            'dibuat',
            "Memulai rekonsiliasi {$kas->nama} per ".tanggal($rekonsiliasi->tanggal),
            $rekonsiliasi,
        );

        return $rekonsiliasi;
    }

    /**
     * Mutasi yang perlu dicocokkan.
     *
     * Yang ditampilkan hanya baris yang belum dicocokkan pada rekonsiliasi
     * lain, ditambah yang sudah dicentang pada rekonsiliasi ini sendiri. Baris
     * yang sudah tuntas pada bulan sebelumnya tidak perlu muncul lagi — ia
     * sudah terbukti ada di rekening koran.
     */
    public function mutasi(Rekonsiliasi $rekonsiliasi): Collection
    {
        $akunId = $rekonsiliasi->akunKas->akun_id;

        return JurnalBaris::query()
            ->join('jurnal as j', 'j.id', '=', 'jurnal_baris.jurnal_id')
            ->where('jurnal_baris.akun_id', $akunId)
            ->where('j.status', Jurnal::DIPOSTING)
            ->whereDate('j.tanggal', '<=', $rekonsiliasi->tanggal)
            ->where(function ($q) use ($rekonsiliasi) {
                $q->whereNull('jurnal_baris.rekonsiliasi_id')
                    ->orWhere('jurnal_baris.rekonsiliasi_id', $rekonsiliasi->id);
            })
            ->orderBy('j.tanggal')
            ->orderBy('j.id')
            ->select([
                'jurnal_baris.*',
                'j.nomor as jurnal_nomor',
                'j.tanggal as jurnal_tanggal',
                'j.keterangan as jurnal_keterangan',
                'j.jenis as jurnal_jenis',
            ])
            ->get();
    }

    /**
     * Menyimpan pilihan centang.
     *
     * @param  array<int,int>  $barisDicentang  id baris jurnal yang muncul di rekening koran
     */
    public function simpan(Rekonsiliasi $rekonsiliasi, array $barisDicentang, float $saldoKoran, ?string $catatan = null): Rekonsiliasi
    {
        $this->pastikanDraf($rekonsiliasi);

        return DB::connection('tenant')->transaction(function () use ($rekonsiliasi, $barisDicentang, $saldoKoran, $catatan) {
            $tersedia = $this->mutasi($rekonsiliasi)->pluck('id');
            $dipilih = collect($barisDicentang)->map(fn ($id) => (int) $id)->intersect($tersedia);

            // Dilepas dahulu seluruhnya lalu dipasang ulang. Menambah dan
            // mengurangi satu per satu menyisakan centang pada baris yang sudah
            // tidak lagi ditampilkan, dan centang seperti itu mustahil dilihat
            // maupun dilepas dari layar.
            JurnalBaris::where('rekonsiliasi_id', $rekonsiliasi->id)
                ->update(['rekonsiliasi_id' => null]);

            if ($dipilih->isNotEmpty()) {
                JurnalBaris::whereIn('id', $dipilih)->update(['rekonsiliasi_id' => $rekonsiliasi->id]);
            }

            $rekonsiliasi->forceFill(['saldo_koran' => round($saldoKoran, 2), 'catatan' => $catatan])->save();

            return $this->hitungUlang($rekonsiliasi->fresh());
        });
    }

    /**
     * Menghitung ulang saldo dan selisihnya.
     *
     * @return Rekonsiliasi dengan saldo_buku dan selisih terbarui
     */
    public function hitungUlang(Rekonsiliasi $rekonsiliasi): Rekonsiliasi
    {
        $ringkas = $this->ringkasan($rekonsiliasi);

        $rekonsiliasi->forceFill([
            'saldo_buku' => $ringkas['saldo_buku'],
            'selisih' => $ringkas['selisih'],
        ])->save();

        return $rekonsiliasi;
    }

    /**
     * Angka-angka rekonsiliasi.
     *
     * @return array{saldo_buku:float,belum_cocok:float,setoran_perjalanan:float,
     *               pembayaran_beredar:float,saldo_seharusnya:float,selisih:float}
     */
    public function ringkasan(Rekonsiliasi $rekonsiliasi): array
    {
        $saldoBuku = $this->bukuBesar->saldo(
            $rekonsiliasi->akunKas->akun_id,
            $rekonsiliasi->tanggal->toDateString(),
        );

        $belum = $this->mutasi($rekonsiliasi)->whereNull('rekonsiliasi_id');

        // Uang masuk yang belum sampai ke bank, dan uang keluar yang belum
        // dipotong bank. Dipisah karena begitulah kertas kerja rekonsiliasi
        // lazim disusun, dan pemakainya mencari keduanya di tempat berbeda.
        $setoran = round($belum->sum(fn ($b) => (float) $b->debit), 2);
        $pembayaran = round($belum->sum(fn ($b) => (float) $b->kredit), 2);

        $belumCocok = round($setoran - $pembayaran, 2);
        $seharusnya = round($saldoBuku - $belumCocok, 2);

        return [
            'saldo_buku' => $saldoBuku,
            'belum_cocok' => $belumCocok,
            'setoran_perjalanan' => $setoran,
            'pembayaran_beredar' => $pembayaran,
            'saldo_seharusnya' => $seharusnya,
            'selisih' => round($seharusnya - (float) $rekonsiliasi->saldo_koran, 2),
        ];
    }

    /**
     * Menyatakan rekonsiliasi selesai.
     *
     * Hanya boleh bila selisihnya nol. Rekonsiliasi yang diselesaikan dengan
     * selisih tersisa tidak membuktikan apa pun, dan justru membuat orang
     * berhenti mencari sebabnya.
     */
    public function selesaikan(Rekonsiliasi $rekonsiliasi): Rekonsiliasi
    {
        $this->pastikanDraf($rekonsiliasi);

        $rekonsiliasi = $this->hitungUlang($rekonsiliasi);

        if (! $rekonsiliasi->cocok()) {
            throw new GalatPembukuan(
                'Masih ada selisih Rp '.rupiah(abs((float) $rekonsiliasi->selisih)).'. '
                .'Sebabnya hampir selalu mutasi bank yang belum dicatat — biaya administrasi, bunga, atau '
                .'pajak bunga. Catat dahulu lewat menu Kas & Bank, lalu centang mutasinya di sini.'
            );
        }

        $rekonsiliasi->forceFill([
            'status' => Rekonsiliasi::SELESAI,
            'diselesaikan_at' => now(),
            'diselesaikan_oleh' => Auth::id(),
        ])->save();

        $this->pencatat->catat(
            'diposting',
            "Menyelesaikan rekonsiliasi {$rekonsiliasi->akunKas->nama} per ".tanggal($rekonsiliasi->tanggal)
            .' — saldo cocok pada Rp '.rupiah($rekonsiliasi->saldo_koran),
            $rekonsiliasi,
        );

        return $rekonsiliasi;
    }

    /**
     * Membuka kembali rekonsiliasi yang sudah selesai.
     *
     * Centangnya dilepas sehingga baris jurnalnya bisa dibatalkan lagi. Dicatat
     * di jejak aktivitas berikut alasannya: bukti bahwa saldo pernah cocok
     * dengan bank ikut hilang, dan orang yang mengandalkannya perlu tahu.
     */
    public function bukaKembali(Rekonsiliasi $rekonsiliasi, string $alasan): Rekonsiliasi
    {
        if ($rekonsiliasi->draf()) {
            throw new GalatPembukuan('Rekonsiliasi ini memang belum diselesaikan.');
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Membuka kembali rekonsiliasi harus disertai alasan tertulis.');
        }

        $sesudahnya = Rekonsiliasi::where('akun_kas_id', $rekonsiliasi->akun_kas_id)
            ->where('tanggal', '>', $rekonsiliasi->tanggal)
            ->exists();

        if ($sesudahnya) {
            throw new GalatPembukuan(
                'Sudah ada rekonsiliasi yang lebih baru untuk tempat uang ini. '
                .'Bukalah yang paling baru lebih dahulu — membuka yang lama sementara yang baru masih '
                .'terkunci akan membuat keduanya tidak bisa dipercaya.'
            );
        }

        $rekonsiliasi->forceFill([
            'status' => Rekonsiliasi::DRAF,
            'diselesaikan_at' => null,
            'diselesaikan_oleh' => null,
        ])->save();

        $this->pencatat->catat(
            'diubah',
            "Membuka kembali rekonsiliasi {$rekonsiliasi->akunKas->nama} per "
            .tanggal($rekonsiliasi->tanggal).": {$alasan}",
            $rekonsiliasi,
        );

        return $rekonsiliasi;
    }

    /** Menghapus rekonsiliasi yang belum selesai, berikut seluruh centangnya. */
    public function hapus(Rekonsiliasi $rekonsiliasi): void
    {
        $this->pastikanDraf($rekonsiliasi);

        DB::connection('tenant')->transaction(function () use ($rekonsiliasi) {
            JurnalBaris::where('rekonsiliasi_id', $rekonsiliasi->id)->update(['rekonsiliasi_id' => null]);

            $keterangan = $rekonsiliasi->akunKas->nama.' per '.tanggal($rekonsiliasi->tanggal);
            $rekonsiliasi->delete();

            $this->pencatat->catat('dihapus', "Menghapus rekonsiliasi draf {$keterangan}");
        });
    }

    public function terakhirSelesai(AkunKas $kas): ?Rekonsiliasi
    {
        return Rekonsiliasi::where('akun_kas_id', $kas->id)
            ->selesai()
            ->orderByDesc('tanggal')
            ->first();
    }

    private function pastikanDraf(Rekonsiliasi $rekonsiliasi): void
    {
        if (! $rekonsiliasi->draf()) {
            throw new GalatPembukuan(
                'Rekonsiliasi ini sudah dinyatakan selesai. Bukalah kembali lebih dahulu bila memang '
                .'harus diubah.'
            );
        }
    }
}
