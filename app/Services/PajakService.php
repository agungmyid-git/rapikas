<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Jurnal;
use App\Models\PajakFinal;
use App\Models\Pengaturan;
use App\Models\Periode;
use App\Models\Usaha;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PPh Final UMKM menurut PP 55/2022.
 *
 * Pasal 57: penghasilan dari usaha dengan peredaran bruto tertentu dikenai
 * Pajak Penghasilan yang bersifat final sebesar 0,5% dari peredaran bruto
 * setiap bulan.
 *
 * Pasal 60 ayat (2): bagi wajib pajak orang pribadi, peredaran bruto sampai
 * Rp500.000.000 dalam satu tahun pajak tidak dikenai Pajak Penghasilan. Batas
 * itu berlaku atas akumulasi sejak awal tahun, bukan atas omzet bulan berjalan
 * — sehingga pada bulan ketika akumulasi melewatinya, sebagian omzet bulan itu
 * dibebaskan dan sisanya dikenai pajak. Perhitungan yang memperlakukan tiap
 * bulan sendiri-sendiri akan salah persis pada bulan itu.
 *
 * Dasar pengenaannya adalah peredaran bruto — penjualan sebelum dikurangi harga
 * pokok maupun beban. Inilah yang paling sering keliru dipahami pemilik usaha,
 * yang mengira pajaknya dihitung dari laba.
 */
class PajakService
{
    public function __construct(
        private JurnalService $jurnal,
        private PencatatAktivitas $pencatat,
    ) {}

    /**
     * Menghitung PPh Final satu bulan dan menyimpannya.
     *
     * Aman diulang: perhitungan bulan yang sama akan diperbarui selama belum
     * dijurnalkan. Angka omzet bisa berubah karena faktur susulan, dan memaksa
     * pemakainya menghapus perhitungan lama hanya menambah langkah.
     */
    public function hitung(Periode $periode): PajakFinal
    {
        $usaha = usaha_aktif();

        if ($usaha?->skema_pajak !== 'pph_final') {
            throw new GalatPembukuan(
                'Usaha ini tidak memakai skema PPh Final UMKM. '
                .'Ubah dahulu di Pengaturan bila memang seharusnya memakai tarif 0,5%.'
            );
        }

        $tahun = (int) $periode->tanggal_mulai->year;
        $bulan = (int) $periode->bulan;

        $lama = PajakFinal::where('tahun', $tahun)->where('bulan', $bulan)->first();

        if ($lama && $lama->jurnal_id) {
            throw new GalatPembukuan(
                "PPh Final {$lama->namaBulan()} sudah dijurnalkan. "
                .'Batalkan jurnalnya lebih dahulu bila perhitungannya perlu diulang.'
            );
        }

        $bruto = $this->peredaranBruto(
            $periode->tanggal_mulai->toDateString(),
            $periode->tanggal_selesai->toDateString(),
        );

        $sebelumnya = $this->brutoKumulatif($tahun, $bulan);
        $kumulatif = round($sebelumnya + $bruto, 2);

        [$dibebaskan, $dasar] = $this->pisahkanPembebasan($usaha, $sebelumnya, $bruto);

        $tarif = (float) $usaha->tarif_pph_final;
        $jumlah = round($dasar * $tarif / 100, 2);

        $isi = [
            'periode_id' => $periode->id,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'omzet_bruto' => $bruto,
            'omzet_kumulatif' => $kumulatif,
            'omzet_dibebaskan' => $dibebaskan,
            'dasar_pengenaan' => $dasar,
            'tarif' => $tarif,
            'jumlah' => $jumlah,
            'status' => PajakFinal::DIHITUNG,
        ];

        $pajak = $lama ? tap($lama)->update($isi) : PajakFinal::create($isi);

        $this->pencatat->catat('dibuat', "Menghitung PPh Final {$pajak->namaBulan()}: Rp ".rupiah($jumlah), $pajak);

        return $pajak->fresh();
    }

    /**
     * Membukukan pajak terutang.
     *
     *     Dr  Beban Pajak Penghasilan Final
     *         Cr  Utang Pajak
     *
     * Pajaknya diakui sebagai beban bulan itu meski disetor bulan berikutnya —
     * itulah maksud basis akrual: beban diakui saat kewajibannya timbul.
     */
    public function jurnalkan(PajakFinal $pajak): PajakFinal
    {
        if ($pajak->jurnal_id) {
            throw new GalatPembukuan("PPh Final {$pajak->namaBulan()} sudah dijurnalkan.");
        }

        if ((float) $pajak->jumlah <= 0) {
            throw new GalatPembukuan(
                "PPh Final {$pajak->namaBulan()} nihil, sehingga tidak ada yang perlu dijurnalkan. "
                .'Laporan nihil tetap wajib disampaikan meski tidak ada jurnalnya.'
            );
        }

        return DB::connection('tenant')->transaction(function () use ($pajak) {
            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $pajak->periode->tanggal_selesai->toDateString(),
                'jenis' => 'penyesuaian',
                'keterangan' => 'PPh Final UMKM '.$pajak->namaBulan().' — 0,5% dari peredaran bruto',
                'sumber_jenis' => 'PajakFinal',
                'sumber_id' => $pajak->id,
            ], [
                ['akun_id' => Pengaturan::akun('akun_pph_final')->id, 'debit' => (float) $pajak->jumlah],
                ['akun_id' => Pengaturan::akun('akun_utang_pajak')->id, 'kredit' => (float) $pajak->jumlah],
            ]);

            $pajak->forceFill(['jurnal_id' => $jurnal->id])->save();

            return $pajak->fresh();
        });
    }

    /**
     * Mencatat penyetoran pajak ke kas negara.
     *
     *     Dr  Utang Pajak
     *         Cr  Kas/Bank
     */
    public function setor(PajakFinal $pajak, string $tanggal, int $akunKasId, ?string $ntpn = null): PajakFinal
    {
        if ($pajak->status === PajakFinal::DISETOR) {
            throw new GalatPembukuan("PPh Final {$pajak->namaBulan()} sudah tercatat disetor.");
        }

        if (! $pajak->jurnal_id) {
            throw new GalatPembukuan('Jurnalkan pajaknya lebih dahulu sebelum mencatat penyetoran.');
        }

        return DB::connection('tenant')->transaction(function () use ($pajak, $tanggal, $akunKasId, $ntpn) {
            $kas = AkunKas::findOrFail($akunKasId);

            $this->jurnal->buatDanPosting([
                'tanggal' => $tanggal,
                'jenis' => 'kas_keluar',
                'referensi' => $ntpn,
                'keterangan' => 'Setoran PPh Final '.$pajak->namaBulan(),
                'sumber_jenis' => 'PajakFinal',
                'sumber_id' => $pajak->id,
            ], [
                ['akun_id' => Pengaturan::akun('akun_utang_pajak')->id, 'debit' => (float) $pajak->jumlah],
                ['akun_id' => $kas->akun_id, 'kredit' => (float) $pajak->jumlah],
            ]);

            $pajak->forceFill([
                'status' => PajakFinal::DISETOR,
                'tanggal_setor' => $tanggal,
                'ntpn' => $ntpn,
            ])->save();

            $this->pencatat->catat('diposting', "Mencatat setoran PPh Final {$pajak->namaBulan()}", $pajak);

            return $pajak->fresh();
        });
    }

    /**
     * Peredaran bruto suatu rentang.
     *
     * Diambil dari mutasi kredit akun kelompok pendapatan di buku besar, bukan
     * dari tabel penjualan. Alasannya: penghasilan usaha bisa juga lahir dari
     * jurnal manual dan dari transaksi kas dengan lawan akun pendapatan, dan
     * semuanya termasuk peredaran bruto.
     *
     * Retur dan potongan penjualan mengurangi, sebab peredaran bruto adalah
     * yang benar-benar diterima atau menjadi hak, bukan harga daftar.
     */
    public function peredaranBruto(string $dari, string $sampai): float
    {
        $akun = Akun::detail()->kelompok('pendapatan')->get();

        $mutasi = DB::connection('tenant')->table('jurnal_baris as b')
            ->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')
            ->whereIn('b.akun_id', $akun->pluck('id'))
            ->where('j.status', Jurnal::DIPOSTING)
            ->whereBetween('j.tanggal', [$dari, $sampai])
            ->groupBy('b.akun_id')
            ->selectRaw('b.akun_id, COALESCE(SUM(b.debit),0) as debit, COALESCE(SUM(b.kredit),0) as kredit')
            ->get()
            ->keyBy('akun_id');

        $total = 0.0;

        foreach ($akun as $a) {
            $m = $mutasi->get($a->id);
            $saldo = $a->saldoDari((float) ($m->debit ?? 0), (float) ($m->kredit ?? 0));
            $total = round($total + $a->nilaiLaporan($saldo), 2);
        }

        return $total;
    }

    /** Peredaran bruto sejak Januari sampai bulan sebelum bulan yang dihitung. */
    private function brutoKumulatif(int $tahun, int $sampaiBulan): float
    {
        if ($sampaiBulan <= 1) {
            return 0.0;
        }

        return $this->peredaranBruto(
            sprintf('%d-01-01', $tahun),
            Carbon::create($tahun, $sampaiBulan - 1, 1)->endOfMonth()->toDateString(),
        );
    }

    /**
     * Membagi omzet bulan berjalan menjadi bagian yang dibebaskan dan bagian
     * yang dikenai pajak.
     *
     * @return array{0:float,1:float} [dibebaskan, dasar pengenaan]
     */
    private function pisahkanPembebasan(Usaha $usaha, float $sebelumnya, float $bruto): array
    {
        // Pembebasan Rp500 juta hanya untuk wajib pajak orang pribadi. Badan
        // usaha — CV, PT, firma, koperasi — dikenai 0,5% sejak rupiah pertama.
        if ($usaha->bentuk_badan !== 'orang_pribadi') {
            return [0.0, $bruto];
        }

        $batas = (float) config('rapikas.pajak.batas_omzet_bebas');
        $sisaPembebasan = max(0.0, round($batas - $sebelumnya, 2));

        $dibebaskan = min($bruto, $sisaPembebasan);

        return [round($dibebaskan, 2), round($bruto - $dibebaskan, 2)];
    }
}
