<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Barang;
use App\Models\Jurnal;
use App\Models\Pengaturan;
use App\Models\Penjualan;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Faktur penjualan: menyimpan, memposting, dan membatalkan.
 *
 * Selama berstatus draf, faktur belum menyentuh apa pun — tidak ada jurnal,
 * tidak ada stok yang berkurang. Semuanya terjadi pada saat diposting, dalam
 * satu transaksi basis data. Pemisahan itu memberi kasir kesempatan memperbaiki
 * salah ketik tanpa meninggalkan jejak koreksi di buku besar.
 *
 * Jurnal yang dibentuk saat posting, untuk penjualan kredit:
 *
 *     Dr  Piutang Usaha            sebesar total tagihan
 *     Dr  Potongan Penjualan       sebesar diskon faktur, bila ada
 *         Cr  Penjualan            sebesar harga sebelum diskon
 *         Cr  PPN Keluaran         bila usaha berstatus PKP
 *         Cr  Pendapatan Lain      sebesar ongkos kirim yang ditagihkan
 *
 *     Dr  Harga Pokok Penjualan    sebesar modal barang yang keluar
 *         Cr  Persediaan
 *
 * Pasangan kedua itulah yang paling sering hilang pada pembukuan UMKM yang
 * dikerjakan manual, dan tanpanya laba yang dilaporkan selalu terlalu besar.
 */
class PenjualanService
{
    public function __construct(
        private JurnalService $jurnal,
        private NomorService $nomor,
        private PersediaanService $persediaan,
        private PencatatAktivitas $pencatat,
    ) {}

    /**
     * @param  array<int,array{barang_id?:int,akun_id?:int,deskripsi?:string,qty:float,harga:float,diskon_persen?:float}>  $baris
     */
    public function buat(array $data, array $baris): Penjualan
    {
        return DB::connection('tenant')->transaction(function () use ($data, $baris) {
            $tanggal = Carbon::parse($data['tanggal']);
            $siap = $this->siapkanBaris($baris);

            $faktur = Penjualan::create($this->pokok($data, $tanggal, $siap) + [
                'nomor' => $data['nomor'] ?? $this->nomor->berikutnya('penjualan', $tanggal),
                'status' => Penjualan::DRAF,
                'dibuat_oleh' => Auth::id(),
            ]);

            $this->tulisBaris($faktur, $siap);
            $this->pencatat->catat('dibuat', "Membuat faktur penjualan {$faktur->nomor}", $faktur);

            return $faktur->load('baris');
        });
    }

    public function ubah(Penjualan $faktur, array $data, array $baris): Penjualan
    {
        if (! $faktur->draf()) {
            throw new GalatPembukuan(
                "Faktur {$faktur->nomor} sudah diposting dan tidak dapat diubah. "
                .'Batalkan lebih dahulu, lalu buat faktur baru.'
            );
        }

        return DB::connection('tenant')->transaction(function () use ($faktur, $data, $baris) {
            $tanggal = Carbon::parse($data['tanggal']);
            $siap = $this->siapkanBaris($baris);
            $sebelum = $faktur->only(['tanggal', 'total']);

            $faktur->update($this->pokok($data, $tanggal, $siap));
            $faktur->baris()->delete();
            $this->tulisBaris($faktur, $siap);

            $this->pencatat->catat('diubah', "Mengubah faktur {$faktur->nomor}", $faktur, $sebelum, $faktur->only(['tanggal', 'total']));

            return $faktur->fresh('baris');
        });
    }

    /**
     * Memposting faktur: mengurangi stok, membentuk jurnal, dan menguncinya.
     *
     * Stok dikeluarkan lebih dahulu karena harga pokoknya baru diketahui
     * sesudah itu — jurnalnya memerlukan angka tersebut.
     */
    public function posting(Penjualan $faktur): Penjualan
    {
        if ($faktur->sudahDiposting()) {
            throw new GalatPembukuan("Faktur {$faktur->nomor} sudah diposting.");
        }

        if ($faktur->status === Penjualan::DIBATALKAN) {
            throw new GalatPembukuan('Faktur yang sudah dibatalkan tidak dapat diposting kembali.');
        }

        if ($faktur->baris()->count() === 0) {
            throw new GalatPembukuan('Faktur belum memiliki satu baris pun.');
        }

        if ($faktur->cara_bayar === Penjualan::TUNAI && ! $faktur->akun_kas_id) {
            throw new GalatPembukuan('Penjualan tunai harus menyebutkan uangnya diterima di kas atau rekening yang mana.');
        }

        if ($faktur->cara_bayar === Penjualan::KREDIT && ! $faktur->kontak_id) {
            throw new GalatPembukuan('Penjualan kredit harus menyebutkan pelanggannya, sebab piutang harus ada yang menanggung.');
        }

        return DB::connection('tenant')->transaction(function () use ($faktur) {
            $totalHpp = $this->keluarkanStok($faktur);

            $faktur->forceFill(['total_hpp' => $totalHpp])->save();

            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $faktur->tanggal,
                'jenis' => 'penjualan',
                'referensi' => $faktur->nomor,
                'keterangan' => $this->keteranganJurnal($faktur),
                'sumber_jenis' => 'Penjualan',
                'sumber_id' => $faktur->id,
            ], $this->barisJurnal($faktur, $totalHpp));

            $faktur->forceFill([
                'status' => Penjualan::DIPOSTING,
                'jurnal_id' => $jurnal->id,
                'diposting_oleh' => Auth::id(),
                'diposting_at' => now(),
                // Penjualan tunai lunas seketika; tidak ada piutang yang lahir.
                // Nilai bawaan nol diambil di sini, bukan dari kolomnya: model
                // yang baru dibuat belum membaca ulang nilai bawaan basis data
                // dan masih memegang null.
                'terbayar' => $faktur->cara_bayar === Penjualan::TUNAI
                    ? (float) $faktur->total
                    : (float) ($faktur->terbayar ?? 0),
            ])->save();

            $this->pencatat->catat('diposting', "Memposting faktur {$faktur->nomor}", $faktur);

            return $faktur->fresh();
        });
    }

    /**
     * Membatalkan faktur yang sudah diposting.
     *
     * Ditolak bila sudah ada uang yang diterima atasnya: pembayarannya harus
     * dibatalkan lebih dahulu, sebab kalau tidak, uang yang sudah masuk kas
     * akan menggantung tanpa piutang yang melunasinya.
     */
    public function batalkan(Penjualan $faktur, string $alasan): Penjualan
    {
        if ($faktur->status === Penjualan::DIBATALKAN) {
            throw new GalatPembukuan("Faktur {$faktur->nomor} sudah dibatalkan.");
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Pembatalan faktur harus disertai alasan tertulis.');
        }

        if ($faktur->cara_bayar === Penjualan::KREDIT && (float) $faktur->terbayar > 0) {
            throw new GalatPembukuan(
                "Faktur {$faktur->nomor} sudah menerima pembayaran sebesar Rp ".rupiah($faktur->terbayar).'. '
                .'Batalkan pembayarannya terlebih dahulu.'
            );
        }

        return DB::connection('tenant')->transaction(function () use ($faktur, $alasan) {
            $this->jurnal->batalkanUntukDokumen($faktur->jurnal, "Pembatalan faktur {$faktur->nomor}: {$alasan}");
            $this->persediaan->batalkanUntuk($faktur);

            $faktur->forceFill([
                'status' => Penjualan::DIBATALKAN,
                'alasan_batal' => $alasan,
                'terbayar' => 0,
                'total_hpp' => 0,
            ])->save();

            $this->pencatat->catat('dibatalkan', "Membatalkan faktur {$faktur->nomor}: {$alasan}", $faktur);

            return $faktur->fresh();
        });
    }

    public function hapus(Penjualan $faktur): void
    {
        if (! $faktur->draf()) {
            throw new GalatPembukuan('Hanya faktur berstatus draf yang dapat dihapus.');
        }

        $nomor = $faktur->nomor;
        $faktur->delete();

        $this->pencatat->catat('dihapus', "Menghapus faktur draf {$nomor}");
    }

    // ---------------------------------------------------------------- privat

    /** Nilai pokok faktur, dihitung ulang dari barisnya — tidak pernah dari masukan. */
    private function pokok(array $data, Carbon $tanggal, array $baris): array
    {
        $usaha = usaha_aktif();

        $subtotal = round(array_sum(array_column($baris, 'jumlah')), 2);
        $diskon = round((float) ($data['diskon'] ?? 0), 2);
        $kirim = round((float) ($data['biaya_kirim'] ?? 0), 2);

        if ($diskon > $subtotal) {
            throw new GalatPembukuan('Diskon faktur tidak boleh melebihi jumlah barangnya.');
        }

        $dpp = round($subtotal - $diskon, 2);

        // PPN hanya dipungut oleh usaha yang sudah dikukuhkan sebagai Pengusaha
        // Kena Pajak. Usaha yang belum PKP dan tetap memungut PPN melanggar
        // Pasal 14 ayat (1) huruf d UU KUP.
        $ppn = $usaha?->memungutPpn()
            ? round($dpp * (float) $usaha->tarif_ppn / 100, 2)
            : 0.0;

        $caraBayar = $data['cara_bayar'] ?? Penjualan::TUNAI;

        return [
            'tanggal' => $tanggal->toDateString(),
            'jatuh_tempo' => $caraBayar === Penjualan::KREDIT
                ? ($data['jatuh_tempo'] ?? $tanggal->copy()->addDays((int) ($data['tempo_hari'] ?? 0))->toDateString())
                : null,
            'kontak_id' => $data['kontak_id'] ?? null,
            'cara_bayar' => $caraBayar,
            'akun_kas_id' => $caraBayar === Penjualan::TUNAI ? ($data['akun_kas_id'] ?? null) : null,
            'referensi' => $data['referensi'] ?? null,
            'keterangan' => $data['keterangan'] ?? null,
            'subtotal' => $subtotal,
            'diskon' => $diskon,
            'biaya_kirim' => $kirim,
            'dpp' => $dpp,
            'ppn' => $ppn,
            'total' => round($dpp + $ppn + $kirim, 2),
        ];
    }

    private function siapkanBaris(array $baris): array
    {
        $siap = [];
        $urutan = 0;

        foreach ($baris as $b) {
            $qty = round((float) ($b['qty'] ?? 0), 4);
            $harga = round((float) ($b['harga'] ?? 0), 2);

            if ($qty == 0.0) {
                continue;
            }

            if ($qty < 0) {
                throw new GalatPembukuan('Kuantitas tidak boleh negatif. Untuk pengembalian barang, buatlah retur penjualan.');
            }

            $barang = isset($b['barang_id']) && $b['barang_id']
                ? Barang::find($b['barang_id'])
                : null;

            if (! $barang && empty($b['akun_id'])) {
                throw new GalatPembukuan('Setiap baris faktur harus menyebutkan barang, atau akun pendapatan bila bukan barang.');
            }

            $kotor = round($qty * $harga, 2);
            $diskonPersen = round((float) ($b['diskon_persen'] ?? 0), 2);
            $diskonNilai = $diskonPersen > 0
                ? round($kotor * $diskonPersen / 100, 2)
                : round((float) ($b['diskon_nilai'] ?? 0), 2);

            if ($diskonNilai > $kotor) {
                throw new GalatPembukuan('Diskon satu baris tidak boleh melebihi nilai barisnya.');
            }

            $siap[] = [
                'barang_id' => $barang?->id,
                'akun_id' => $b['akun_id'] ?? null,
                'deskripsi' => $b['deskripsi'] ?? $barang?->nama ?? '-',
                'qty' => $qty,
                'satuan' => $b['satuan'] ?? $barang?->satuan,
                'harga' => $harga,
                'diskon_persen' => $diskonPersen,
                'diskon_nilai' => $diskonNilai,
                'jumlah' => round($kotor - $diskonNilai, 2),
                'hpp_satuan' => 0,
                'hpp_total' => 0,
                'urutan' => $urutan++,
            ];
        }

        if ($siap === []) {
            throw new GalatPembukuan('Faktur harus memuat sekurang-kurangnya satu baris berisi.');
        }

        return $siap;
    }

    private function tulisBaris(Penjualan $faktur, array $baris): void
    {
        $sekarang = now();

        $faktur->baris()->insert(array_map(fn ($b) => $b + [
            'penjualan_id' => $faktur->id,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ], $baris));
    }

    /** Mengeluarkan stok tiap baris dan mengembalikan jumlah harga pokoknya. */
    private function keluarkanStok(Penjualan $faktur): float
    {
        $total = 0.0;

        foreach ($faktur->baris()->with('barang')->get() as $baris) {
            if (! $baris->barang || ! $baris->barang->dicatatStoknya()) {
                continue;
            }

            $hasil = $this->persediaan->keluar(
                $baris->barang,
                $faktur->tanggal,
                (float) $baris->qty,
                'penjualan',
                $faktur,
                "Faktur {$faktur->nomor}",
            );

            $baris->forceFill([
                'hpp_satuan' => $hasil['hpp_satuan'],
                'hpp_total' => $hasil['hpp_total'],
            ])->save();

            $total = round($total + $hasil['hpp_total'], 2);
        }

        return $total;
    }

    /**
     * Merakit baris jurnal.
     *
     * Pendapatan dikumpulkan per akun, bukan per baris faktur: faktur dengan
     * tiga puluh baris barang yang semuanya bermuara ke akun Penjualan tidak
     * perlu menjadi tiga puluh baris jurnal.
     */
    private function barisJurnal(Penjualan $faktur, float $totalHpp): array
    {
        $baris = [];

        // ---- Sisi debit: piutang atau kas
        if ($faktur->cara_bayar === Penjualan::TUNAI) {
            $akunKas = $faktur->akunKas()->with('akun')->firstOrFail();
            $baris[] = [
                'akun_id' => $akunKas->akun_id,
                'debit' => (float) $faktur->total,
                'keterangan' => 'Penerimaan tunai '.$faktur->nomor,
            ];
        } else {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_piutang')->id,
                'kontak_id' => $faktur->kontak_id,
                'debit' => (float) $faktur->total,
                'keterangan' => 'Piutang '.($faktur->kontak?->nama ?? ''),
            ];
        }

        if ((float) $faktur->diskon > 0) {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_diskon_penjualan')->id,
                'debit' => (float) $faktur->diskon,
                'keterangan' => 'Potongan penjualan',
            ];
        }

        // ---- Sisi kredit: pendapatan per akun
        $perAkun = [];

        foreach ($faktur->baris()->with('barang')->get() as $b) {
            $akunId = $b->akun_id
                ?? ($b->barang ? $b->barang->akunPenjualan()->id : Pengaturan::akun('akun_penjualan')->id);

            $perAkun[$akunId] = round(($perAkun[$akunId] ?? 0) + (float) $b->jumlah, 2);
        }

        foreach ($perAkun as $akunId => $jumlah) {
            if ($jumlah == 0.0) {
                continue;
            }

            $baris[] = [
                'akun_id' => $akunId,
                'kredit' => $jumlah,
                'keterangan' => 'Penjualan '.$faktur->nomor,
            ];
        }

        if ((float) $faktur->ppn > 0) {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_ppn_keluaran')->id,
                'kredit' => (float) $faktur->ppn,
                'keterangan' => 'PPN keluaran '.$faktur->nomor,
            ];
        }

        if ((float) $faktur->biaya_kirim > 0) {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_ongkos_kirim')->id,
                'kredit' => (float) $faktur->biaya_kirim,
                'keterangan' => 'Ongkos kirim ditagihkan',
            ];
        }

        // ---- Harga pokok barang yang keluar
        if ($totalHpp > 0) {
            $baris = array_merge($baris, $this->barisHpp($faktur));
        }

        return $baris;
    }

    /** @return array<int,array<string,mixed>> */
    private function barisHpp(Penjualan $faktur): array
    {
        $hpp = [];
        $persediaan = [];

        foreach ($faktur->baris()->with('barang')->get() as $b) {
            if (! $b->barang || ! $b->barang->dicatatStoknya() || (float) $b->hpp_total == 0.0) {
                continue;
            }

            $akunHpp = $b->barang->akunHpp()->id;
            $akunPersediaan = $b->barang->akunPersediaan()->id;

            $hpp[$akunHpp] = round(($hpp[$akunHpp] ?? 0) + (float) $b->hpp_total, 2);
            $persediaan[$akunPersediaan] = round(($persediaan[$akunPersediaan] ?? 0) + (float) $b->hpp_total, 2);
        }

        $baris = [];

        foreach ($hpp as $akunId => $jumlah) {
            $baris[] = ['akun_id' => $akunId, 'debit' => $jumlah, 'keterangan' => 'Harga pokok '.$faktur->nomor];
        }

        foreach ($persediaan as $akunId => $jumlah) {
            $baris[] = ['akun_id' => $akunId, 'kredit' => $jumlah, 'keterangan' => 'Pengurangan persediaan '.$faktur->nomor];
        }

        return $baris;
    }

    private function keteranganJurnal(Penjualan $faktur): string
    {
        $nama = $faktur->kontak?->nama;

        return $faktur->cara_bayar === Penjualan::TUNAI
            ? 'Penjualan tunai'.($nama ? ' kepada '.$nama : '')
            : 'Penjualan kredit kepada '.($nama ?? 'pelanggan');
    }

    /** Dipakai controller untuk menyiapkan pilihan akun pendapatan di formulir. */
    public function akunPendapatan()
    {
        return Akun::detail()->aktif()->kelompok(['pendapatan', 'pendapatan_lain'])->orderBy('kode')->get();
    }
}
