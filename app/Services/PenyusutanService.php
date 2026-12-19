<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\AsetTetap;
use App\Models\Jurnal;
use App\Models\Penyusutan;
use App\Models\Periode;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Penyusutan aset tetap, dijalankan sekali tiap akhir bulan.
 *
 * SAK EMKM paragraf 11.10 membolehkan garis lurus atau saldo menurun; RapiKas
 * memakai garis lurus. Jurnalnya:
 *
 *     Dr  Beban Penyusutan
 *         Cr  Akumulasi Penyusutan
 *
 * Seluruh aset satu periode dijadikan satu bukti jurnal, bukan satu jurnal per
 * aset. Usaha dengan dua puluh aset akan menghasilkan dua puluh jurnal tiap
 * bulan, dan buku besar yang penuh oleh jurnal penyusutan menjadi sukar dibaca
 * justru pada saat yang paling dibutuhkan.
 *
 * Satu aset hanya boleh disusutkan sekali per periode; batas itu ditegakkan
 * oleh indeks unik di tabel, bukan hanya oleh pemeriksaan di sini.
 */
class PenyusutanService
{
    public function __construct(
        private JurnalService $jurnal,
        private PencatatAktivitas $pencatat,
    ) {}

    /**
     * Menghitung penyusutan seluruh aset aktif untuk satu periode.
     *
     * @return array{jumlah:int,total:float,jurnal:?Jurnal}
     */
    public function jalankan(Periode $periode): array
    {
        if (! $periode->terbuka()) {
            throw new GalatPembukuan("Periode {$periode->nama} sudah ditutup.");
        }

        $akhir = $periode->tanggal_selesai;

        return DB::connection('tenant')->transaction(function () use ($periode, $akhir) {
            $baris = [];
            $catatan = [];
            $total = 0.0;

            $aset = AsetTetap::aktif()
                ->whereDate('tanggal_perolehan', '<=', $akhir)
                ->whereDoesntHave('penyusutan', fn ($q) => $q->where('periode_id', $periode->id))
                ->orderBy('kode')
                ->get();

            foreach ($aset as $a) {
                $beban = $a->bebanUntuk($akhir);

                if ($beban <= 0) {
                    continue;
                }

                $akumulasi = round((float) $a->akumulasi + $beban, 2);

                $baris[] = ['akun_id' => $a->akun_beban_id, 'debit' => $beban, 'keterangan' => 'Penyusutan '.$a->nama];
                $baris[] = ['akun_id' => $a->akun_akumulasi_id, 'kredit' => $beban, 'keterangan' => 'Akumulasi '.$a->nama];

                $catatan[] = ['aset' => $a, 'beban' => $beban, 'akumulasi' => $akumulasi];
                $total = round($total + $beban, 2);
            }

            if ($baris === []) {
                return ['jumlah' => 0, 'total' => 0.0, 'jurnal' => null];
            }

            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $akhir->toDateString(),
                'jenis' => 'penyusutan',
                'keterangan' => 'Penyusutan aset tetap '.$periode->nama,
            ], $baris);

            foreach ($catatan as $c) {
                Penyusutan::create([
                    'aset_id' => $c['aset']->id,
                    'periode_id' => $periode->id,
                    'tanggal' => $akhir->toDateString(),
                    'jumlah' => $c['beban'],
                    'akumulasi_setelah' => $c['akumulasi'],
                    'jurnal_id' => $jurnal->id,
                ]);

                $c['aset']->forceFill(['akumulasi' => $c['akumulasi']])->save();
            }

            $this->pencatat->catat(
                'diposting',
                'Menghitung penyusutan '.$periode->nama.' untuk '.count($catatan).' aset, Rp '.rupiah($total),
                $jurnal,
            );

            return ['jumlah' => count($catatan), 'total' => $total, 'jurnal' => $jurnal];
        });
    }

    /**
     * Mencatat perolehan aset tetap sekaligus jurnalnya.
     *
     * Aset yang dibeli tunai atau kredit sama-sama lewat sini; yang membedakan
     * hanya akun lawannya.
     */
    public function catatPerolehan(array $data, int $akunLawanId): AsetTetap
    {
        return DB::connection('tenant')->transaction(function () use ($data, $akunLawanId) {
            $aset = AsetTetap::create($data + ['dibuat_oleh' => Auth::id(), 'status' => AsetTetap::AKTIF]);

            $this->jurnal->buatDanPosting([
                'tanggal' => $aset->tanggal_perolehan,
                'jenis' => 'umum',
                'referensi' => $aset->kode,
                'keterangan' => 'Perolehan aset tetap '.$aset->nama,
                'sumber_jenis' => 'AsetTetap',
                'sumber_id' => $aset->id,
            ], [
                ['akun_id' => $aset->akun_aset_id, 'debit' => (float) $aset->harga_perolehan, 'keterangan' => $aset->nama],
                ['akun_id' => $akunLawanId, 'kredit' => (float) $aset->harga_perolehan, 'keterangan' => 'Pembayaran '.$aset->nama],
            ]);

            $this->pencatat->catat('dibuat', "Mencatat aset tetap {$aset->kode} — {$aset->nama}", $aset);

            return $aset;
        });
    }

    /**
     * Melepas aset: dijual, dihibahkan, atau dibuang.
     *
     * Selisih antara harga jual dan nilai bukunya diakui sebagai keuntungan
     * atau kerugian pelepasan, bukan sebagai pendapatan penjualan — menjual
     * etalase bekas bukan kegiatan usaha toko buah.
     */
    public function lepas(AsetTetap $aset, string $tanggal, float $nilaiJual, ?int $akunKasId, string $keterangan = ''): AsetTetap
    {
        if ($aset->status !== AsetTetap::AKTIF) {
            throw new GalatPembukuan("Aset {$aset->nama} sudah tidak aktif.");
        }

        return DB::connection('tenant')->transaction(function () use ($aset, $tanggal, $nilaiJual, $akunKasId, $keterangan) {
            $nilaiBuku = $aset->nilaiBuku();
            $selisih = round($nilaiJual - $nilaiBuku, 2);

            $baris = [];

            if ($nilaiJual > 0) {
                $kas = $akunKasId
                    ? AkunKas::findOrFail($akunKasId)
                    : throw new GalatPembukuan('Sebutkan uang hasil pelepasan diterima di kas atau rekening yang mana.');

                $baris[] = ['akun_id' => $kas->akun_id, 'debit' => $nilaiJual, 'keterangan' => 'Hasil pelepasan '.$aset->nama];
            }

            if ((float) $aset->akumulasi > 0) {
                $baris[] = ['akun_id' => $aset->akun_akumulasi_id, 'debit' => (float) $aset->akumulasi, 'keterangan' => 'Menghapus akumulasi penyusutan'];
            }

            $baris[] = ['akun_id' => $aset->akun_aset_id, 'kredit' => (float) $aset->harga_perolehan, 'keterangan' => 'Menghapus '.$aset->nama];

            if ($selisih > 0) {
                $baris[] = ['akun_id' => $this->akun('7-1102'), 'kredit' => $selisih, 'keterangan' => 'Keuntungan pelepasan aset'];
            } elseif ($selisih < 0) {
                $baris[] = ['akun_id' => $this->akun('7-2102'), 'debit' => abs($selisih), 'keterangan' => 'Kerugian pelepasan aset'];
            }

            $this->jurnal->buatDanPosting([
                'tanggal' => $tanggal,
                'jenis' => 'umum',
                'referensi' => $aset->kode,
                'keterangan' => 'Pelepasan aset tetap '.$aset->nama.($keterangan ? ' — '.$keterangan : ''),
                'sumber_jenis' => 'AsetTetap',
                'sumber_id' => $aset->id,
            ], $baris);

            $aset->forceFill([
                'status' => AsetTetap::DILEPAS,
                'tanggal_pelepasan' => $tanggal,
                'nilai_pelepasan' => $nilaiJual,
                'keterangan' => $keterangan ?: $aset->keterangan,
            ])->save();

            $this->pencatat->catat('diubah', "Melepas aset {$aset->kode} — {$aset->nama}", $aset);

            return $aset->fresh();
        });
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id')
            ?? throw new GalatPembukuan("Akun {$kode} tidak ada di bagan akun.");
    }
}
