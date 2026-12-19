<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\Periode;
use App\Models\Rekonsiliasi;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya pintu masuk pembuatan jurnal.
 *
 * Setiap modul — penjualan, pembelian, kas, pembayaran, penyusutan, pajak,
 * tutup buku — bermuara ke sini. Tidak ada satu pun yang boleh menulis ke tabel
 * jurnal_baris sendiri. Aturannya ditegakkan di satu tempat justru karena modul
 * akan terus bertambah: aturan yang disalin ke sepuluh tempat akan berbeda di
 * tempat kesebelas, dan yang berbeda itu baru ketahuan setahun kemudian sebagai
 * neraca yang tidak seimbang.
 *
 * Empat aturan yang ditegakkan di sini:
 *
 *   1. Debit harus sama dengan kredit.
 *   2. Hanya akun detail yang boleh menerima angka.
 *   3. Periode tanggal jurnal harus masih terbuka.
 *   4. Jurnal yang sudah diposting tidak bisa diubah, hanya dibatalkan.
 */
class JurnalService
{
    public function __construct(
        private NomorService $nomor,
        private PencatatAktivitas $pencatat,
    ) {}

    /**
     * Membuat jurnal berstatus draf.
     *
     * @param  array<int,array{akun_id:int,debit?:float,kredit?:float,keterangan?:string,kontak_id?:int}>  $baris
     */
    public function buat(array $data, array $baris): Jurnal
    {
        $tanggal = $this->tanggal($data['tanggal']);
        $this->pastikanPeriodeTerbuka($tanggal);

        $siap = $this->siapkanBaris($baris);
        $total = $this->jumlahkan($siap);

        return DB::connection('tenant')->transaction(function () use ($data, $siap, $total, $tanggal) {
            $jurnal = Jurnal::create([
                'nomor' => $data['nomor'] ?? $this->nomor->berikutnya($data['jenis'] ?? 'jurnal', $tanggal),
                'tanggal' => $tanggal->toDateString(),
                'jenis' => $data['jenis'] ?? 'umum',
                'periode_id' => Periode::untukTanggal($tanggal->toDateString())?->id,
                'referensi' => $data['referensi'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
                'sumber_jenis' => $data['sumber_jenis'] ?? null,
                'sumber_id' => $data['sumber_id'] ?? null,
                'total_debit' => $total['debit'],
                'total_kredit' => $total['kredit'],
                'status' => Jurnal::DRAF,
                'dibuat_oleh' => Auth::id(),
            ]);

            $this->tulisBaris($jurnal, $siap);
            $this->pencatat->catat('dibuat', "Membuat jurnal {$jurnal->nomor}", $jurnal);

            return $jurnal->load('baris');
        });
    }

    /** Membuat lalu langsung memposting. Dipakai modul yang jurnalnya otomatis. */
    public function buatDanPosting(array $data, array $baris): Jurnal
    {
        return DB::connection('tenant')->transaction(function () use ($data, $baris) {
            return $this->posting($this->buat($data, $baris));
        });
    }

    public function ubah(Jurnal $jurnal, array $data, array $baris): Jurnal
    {
        if (! $jurnal->draf()) {
            throw new GalatPembukuan('Jurnal yang sudah diposting tidak dapat diubah. Batalkan lebih dahulu, lalu buat jurnal baru.');
        }

        if ($jurnal->dariDokumen()) {
            throw new GalatPembukuan('Jurnal ini terbentuk otomatis dari dokumen lain. Ubahlah dokumennya, bukan jurnalnya.');
        }

        $tanggal = $this->tanggal($data['tanggal']);
        $this->pastikanPeriodeTerbuka($tanggal);

        // Tanggal boleh dipindahkan ke periode lain, tetapi periode tujuannya
        // pun harus terbuka — kalau tidak, jurnal bisa diselundupkan ke bulan
        // yang laporannya sudah diserahkan.
        $this->pastikanPeriodeTerbuka($jurnal->tanggal);

        $siap = $this->siapkanBaris($baris);
        $total = $this->jumlahkan($siap);

        return DB::connection('tenant')->transaction(function () use ($jurnal, $data, $siap, $total, $tanggal) {
            $sebelum = $jurnal->only(['tanggal', 'keterangan', 'total_debit']);

            $jurnal->update([
                'tanggal' => $tanggal->toDateString(),
                'jenis' => $data['jenis'] ?? $jurnal->jenis,
                'periode_id' => Periode::untukTanggal($tanggal->toDateString())?->id,
                'referensi' => $data['referensi'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
                'total_debit' => $total['debit'],
                'total_kredit' => $total['kredit'],
            ]);

            $jurnal->baris()->delete();
            $this->tulisBaris($jurnal, $siap);

            $this->pencatat->catat(
                'diubah',
                "Mengubah jurnal {$jurnal->nomor}",
                $jurnal,
                $sebelum,
                $jurnal->only(['tanggal', 'keterangan', 'total_debit']),
            );

            return $jurnal->fresh('baris');
        });
    }

    /** Mengunci jurnal dan memasukkannya ke buku besar. */
    public function posting(Jurnal $jurnal): Jurnal
    {
        if ($jurnal->sudahDiposting()) {
            throw new GalatPembukuan("Jurnal {$jurnal->nomor} sudah diposting.");
        }

        if ($jurnal->dibatalkan()) {
            throw new GalatPembukuan('Jurnal yang sudah dibatalkan tidak dapat diposting kembali.');
        }

        if ($jurnal->baris()->count() < 2) {
            throw new GalatPembukuan('Jurnal harus memuat sekurang-kurangnya dua baris.');
        }

        $selisih = $jurnal->selisih();

        if ($selisih !== 0.0) {
            throw new GalatPembukuan(
                'Jurnal belum seimbang. Selisih debit dan kredit sebesar Rp '.rupiah(abs($selisih)).'.'
            );
        }

        if ((float) $jurnal->total_debit <= 0) {
            throw new GalatPembukuan('Nilai jurnal harus lebih besar dari nol.');
        }

        $this->pastikanPeriodeTerbuka($jurnal->tanggal);

        $jurnal->update([
            'status' => Jurnal::DIPOSTING,
            'diposting_oleh' => Auth::id(),
            'diposting_at' => now(),
        ]);

        $this->pencatat->catat('diposting', "Memposting jurnal {$jurnal->nomor}", $jurnal);

        return $jurnal;
    }

    /**
     * Membatalkan jurnal.
     *
     * Jurnal yang sudah diposting tidak pernah dihapus. Ia tetap ada di buku
     * besar dengan status dibatalkan, supaya nomor yang sudah tercetak di nota
     * pelanggan masih bisa ditelusuri, dan supaya tidak ada lubang di urutan
     * nomor yang tak bisa dijelaskan saat diperiksa.
     */
    public function batalkan(Jurnal $jurnal, string $alasan): Jurnal
    {
        if ($jurnal->dibatalkan()) {
            throw new GalatPembukuan("Jurnal {$jurnal->nomor} sudah dibatalkan.");
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Pembatalan jurnal harus disertai alasan tertulis.');
        }

        $this->pastikanPeriodeTerbuka($jurnal->tanggal);

        /*
         * Yang mengunci adalah rekonsiliasi yang sudah dinyatakan selesai,
         * bukan sekadar adanya centang. Rekonsiliasi yang dibuka kembali
         * mempertahankan centangnya — supaya pekerjaan mencocokkan tidak
         * hilang — tetapi berhenti mengunci, sebab justru itulah gunanya
         * dibuka: memperbaiki sesuatu di dalamnya.
         */
        $terkunci = $jurnal->baris()
            ->whereHas('rekonsiliasi', fn ($q) => $q->where('status', Rekonsiliasi::SELESAI))
            ->exists();

        if ($terkunci) {
            throw new GalatPembukuan(
                'Jurnal ini memuat mutasi kas yang sudah dicocokkan dengan rekening koran. '
                .'Bukalah kembali rekonsiliasinya lebih dahulu — saldo yang sudah dibuktikan cocok dengan '
                .'bank tidak boleh berubah diam-diam.'
            );
        }

        $jurnal->update([
            'status' => Jurnal::DIBATALKAN,
            'dibatalkan_oleh' => Auth::id(),
            'dibatalkan_at' => now(),
            'alasan_batal' => $alasan,
        ]);

        $this->pencatat->catat('dibatalkan', "Membatalkan jurnal {$jurnal->nomor}: {$alasan}", $jurnal);

        return $jurnal;
    }

    /** Menghapus jurnal draf. Jurnal yang sudah diposting tidak bisa sampai ke sini. */
    public function hapus(Jurnal $jurnal): void
    {
        if (! $jurnal->draf()) {
            throw new GalatPembukuan('Hanya jurnal berstatus draf yang dapat dihapus. Jurnal yang sudah diposting harus dibatalkan.');
        }

        $nomor = $jurnal->nomor;
        $jurnal->delete();

        $this->pencatat->catat('dihapus', "Menghapus jurnal draf {$nomor}");
    }

    /**
     * Membatalkan jurnal sebuah dokumen, lalu melepaskan tautannya.
     *
     * Dipakai saat faktur atau pembayaran dibatalkan: dokumennya sendiri yang
     * tahu kapan jurnalnya tidak lagi berlaku.
     */
    public function batalkanUntukDokumen(?Jurnal $jurnal, string $alasan): void
    {
        if ($jurnal && ! $jurnal->dibatalkan()) {
            $this->batalkan($jurnal, $alasan);
        }
    }

    // ---------------------------------------------------------------- privat

    private function tanggal(string|Carbon $tanggal): Carbon
    {
        return $tanggal instanceof Carbon ? $tanggal->copy() : Carbon::parse($tanggal);
    }

    /**
     * Periode yang memuat tanggal ini harus terbuka.
     *
     * Tanggal yang jatuh di luar semua periode juga ditolak. Itu hampir selalu
     * salah ketik tahun — 2025 ditulis 2205 — dan menerimanya berarti angka itu
     * hilang dari semua laporan tanpa ada yang menyadarinya.
     */
    private function pastikanPeriodeTerbuka(Carbon $tanggal): void
    {
        $periode = Periode::untukTanggal($tanggal->toDateString());

        if (! $periode) {
            throw new GalatPembukuan(
                'Tanggal '.tanggal($tanggal).' tidak termasuk dalam tahun buku mana pun. '
                .'Periksa kembali tanggalnya, atau buka tahun buku yang bersangkutan lebih dahulu.'
            );
        }

        if (! $periode->terbuka()) {
            throw new GalatPembukuan(
                "Periode {$periode->nama} sudah ditutup, sehingga tidak dapat menerima atau mengubah transaksi. "
                .'Bukalah kembali periode itu bila memang harus dikoreksi.'
            );
        }

        if (! $periode->tahunBuku->terbuka()) {
            throw new GalatPembukuan("Tahun buku {$periode->tahunBuku->nama} sudah ditutup.");
        }
    }

    /**
     * Memeriksa dan merapikan baris jurnal.
     *
     * @return array<int,array<string,mixed>>
     */
    private function siapkanBaris(array $baris): array
    {
        $siap = [];
        $urutan = 0;

        foreach ($baris as $b) {
            $debit = round((float) ($b['debit'] ?? 0), 2);
            $kredit = round((float) ($b['kredit'] ?? 0), 2);

            // Baris kosong dilewati diam-diam: formulir jurnal menyediakan
            // beberapa baris sekaligus dan wajar bila tidak semuanya terisi.
            if ($debit == 0.0 && $kredit == 0.0) {
                continue;
            }

            if ($debit < 0 || $kredit < 0) {
                throw new GalatPembukuan('Nilai debit dan kredit tidak boleh negatif. Untuk membalik arah, pindahkan angkanya ke kolom sebelahnya.');
            }

            if ($debit > 0 && $kredit > 0) {
                throw new GalatPembukuan('Satu baris jurnal hanya boleh diisi pada kolom debit atau kolom kredit, tidak keduanya.');
            }

            $akun = Akun::find($b['akun_id'] ?? null);

            if (! $akun) {
                throw new GalatPembukuan('Ada baris jurnal yang belum dipilih akunnya.');
            }

            if (! $akun->detail) {
                throw new GalatPembukuan(
                    "Akun {$akun->label()} adalah akun induk dan tidak dapat menerima transaksi. "
                    .'Pilihlah salah satu akun rinciannya.'
                );
            }

            if (! $akun->aktif) {
                throw new GalatPembukuan("Akun {$akun->label()} sudah tidak aktif.");
            }

            $siap[] = [
                'akun_id' => $akun->id,
                'kontak_id' => $b['kontak_id'] ?? null,
                'debit' => $debit,
                'kredit' => $kredit,
                'keterangan' => $b['keterangan'] ?? null,
                'urutan' => $urutan++,
            ];
        }

        if (count($siap) < 2) {
            throw new GalatPembukuan('Jurnal harus memuat sekurang-kurangnya dua baris yang berisi angka.');
        }

        return $siap;
    }

    /** @return array{debit:float,kredit:float} */
    private function jumlahkan(array $baris): array
    {
        return [
            'debit' => round(array_sum(array_column($baris, 'debit')), 2),
            'kredit' => round(array_sum(array_column($baris, 'kredit')), 2),
        ];
    }

    private function tulisBaris(Jurnal $jurnal, array $baris): void
    {
        $sekarang = now();

        $jurnal->baris()->insert(array_map(fn ($b) => $b + [
            'jurnal_id' => $jurnal->id,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ], $baris));
    }
}
