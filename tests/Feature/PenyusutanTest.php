<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\AsetTetap;
use App\Models\Periode;
use App\Services\BukuBesarService;
use App\Services\PenyusutanService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Penyusutan aset tetap dengan metode garis lurus.
 *
 * SAK EMKM paragraf 11.7 mengukur aset tetap pada biaya perolehan dikurangi
 * akumulasi penyusutan. Yang diuji: penyusutan dimulai bulan sesudah perolehan,
 * satu aset hanya disusutkan sekali per periode, dan akumulasinya berhenti tepat
 * pada dasar penyusutan tanpa terlewati oleh pembulatan bulanan.
 */
class PenyusutanTest extends TestCase
{
    private PenyusutanService $penyusutan;

    private BukuBesarService $bukuBesar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->penyusutan = app(PenyusutanService::class);
        $this->bukuBesar = app(BukuBesarService::class);
    }

    public function test_perolehan_aset_membentuk_jurnal(): void
    {
        $aset = $this->aset(harga: 24_000_000, umur: 48, tanggal: $this->tanggal(1, 15));

        $this->assertSame(500_000.0, $aset->penyusutanPerBulan(), 'Rp24 juta dibagi 48 bulan.');
        $this->assertSame(24_000_000.0, $this->bukuBesar->saldo($this->akun('1-2101')));
        $this->assertSame(24_000_000.0, $this->bukuBesar->saldo($this->akun('2-1101')),
            'Dibeli secara kredit, jadi menimbulkan utang usaha.');
    }

    public function test_penyusutan_belum_berjalan_pada_bulan_perolehan(): void
    {
        $this->aset(harga: 24_000_000, umur: 48, tanggal: $this->tanggal(1, 15));

        $hasil = $this->penyusutan->jalankan($this->periode(1));

        $this->assertSame(0, $hasil['jumlah'],
            'Aset yang dibeli tanggal 15 tidak disusutkan pada bulan itu juga.');
    }

    public function test_penyusutan_berjalan_mulai_bulan_berikutnya(): void
    {
        $aset = $this->aset(harga: 24_000_000, umur: 48, tanggal: $this->tanggal(1, 15));

        $hasil = $this->penyusutan->jalankan($this->periode(2));

        $this->assertSame(1, $hasil['jumlah']);
        $this->assertSame(500_000.0, $hasil['total']);

        $this->assertSame(500_000.0, $this->bukuBesar->saldo($this->akun('6-1105')), 'Beban penyusutan.');
        $this->assertSame(500_000.0, $this->bukuBesar->saldo($this->akun('1-2102')), 'Akumulasi penyusutan.');
        $this->assertSame(23_500_000.0, $aset->fresh()->nilaiBuku());
    }

    public function test_satu_aset_hanya_disusutkan_sekali_per_periode(): void
    {
        $this->aset(harga: 24_000_000, umur: 48, tanggal: $this->tanggal(1, 15));

        $this->penyusutan->jalankan($this->periode(2));
        $kedua = $this->penyusutan->jalankan($this->periode(2));

        $this->assertSame(0, $kedua['jumlah'],
            'Menjalankan penyusutan dua kali dalam satu bulan tidak boleh menggandakan bebannya.');
        $this->assertSame(500_000.0, $this->bukuBesar->saldo($this->akun('6-1105')));
    }

    public function test_akumulasi_berhenti_tepat_pada_dasar_penyusutan(): void
    {
        // Umur tiga bulan atas Rp1.000.000 -> Rp333.333,33 per bulan.
        // Bulan terakhir harus mengambil sisanya supaya akumulasi tepat 1 juta.
        $aset = $this->aset(harga: 1_000_000, umur: 3, tanggal: $this->tanggal(1, 5));

        foreach ([2, 3, 4, 5] as $bulan) {
            $this->penyusutan->jalankan($this->periode($bulan));
        }

        $aset->refresh();

        $this->assertSame('1000000.00', $aset->akumulasi,
            'Akumulasi harus berhenti tepat pada dasar penyusutan, tidak lebih.');
        $this->assertSame(0.0, $aset->nilaiBuku());
        $this->assertTrue($aset->tersusutPenuh());
    }

    public function test_nilai_residu_tidak_ikut_disusutkan(): void
    {
        $aset = $this->aset(harga: 10_000_000, umur: 10, tanggal: $this->tanggal(1, 5), residu: 2_000_000);

        $this->assertSame(8_000_000.0, $aset->dasarPenyusutan());
        $this->assertSame(800_000.0, $aset->penyusutanPerBulan());

        foreach (range(2, 12) as $bulan) {
            $this->penyusutan->jalankan($this->periode($bulan));
        }

        $this->assertSame(2_000_000.0, $aset->fresh()->nilaiBuku(),
            'Nilai buku berhenti pada nilai residu, bukan nol.');
    }

    public function test_pelepasan_aset_mencatat_untung_atau_rugi(): void
    {
        $aset = $this->aset(harga: 10_000_000, umur: 10, tanggal: $this->tanggal(1, 5));

        foreach ([2, 3, 4, 5, 6] as $bulan) {
            $this->penyusutan->jalankan($this->periode($bulan));
        }

        // Akumulasi 5 juta, nilai buku 5 juta. Dijual 6 juta -> untung 1 juta.
        $this->penyusutan->lepas(
            $aset->fresh(),
            $this->tanggal(7, 10),
            6_000_000,
            AkunKas::firstOrFail()->id,
            'Dijual ke pedagang loak',
        );

        $this->assertSame(1_000_000.0, $this->bukuBesar->saldo($this->akun('7-1102')),
            'Selisih di atas nilai buku menjadi Pendapatan Lain, bukan penjualan.');
        $this->assertSame(0.0, $this->bukuBesar->saldo($this->akun('1-2101')), 'Aset dihapus dari neraca.');
        $this->assertSame(0.0, $this->bukuBesar->saldo($this->akun('1-2102')), 'Akumulasinya ikut dihapus.');
        $this->assertSame(AsetTetap::DILEPAS, $aset->fresh()->status);
    }

    public function test_pelepasan_di_bawah_nilai_buku_menjadi_kerugian(): void
    {
        $aset = $this->aset(harga: 10_000_000, umur: 10, tanggal: $this->tanggal(1, 5));

        $this->penyusutan->jalankan($this->periode(2));

        // Nilai buku 9 juta, dijual 7 juta -> rugi 2 juta.
        $this->penyusutan->lepas($aset->fresh(), $this->tanggal(3, 1), 7_000_000,
            AkunKas::firstOrFail()->id);

        $this->assertSame(2_000_000.0, $this->bukuBesar->saldo($this->akun('7-2102')));
    }

    // ---------------------------------------------------------------- bantu

    private function aset(float $harga, int $umur, string $tanggal, float $residu = 0): AsetTetap
    {
        return $this->penyusutan->catatPerolehan([
            'kode' => 'AT-'.uniqid(),
            'nama' => 'Kulkas pendingin',
            'kategori' => 'Peralatan',
            'tanggal_perolehan' => $tanggal,
            'harga_perolehan' => $harga,
            'nilai_residu' => $residu,
            'umur_bulan' => $umur,
            'metode' => 'garis_lurus',
            'akun_aset_id' => $this->akun('1-2101'),
            'akun_akumulasi_id' => $this->akun('1-2102'),
            'akun_beban_id' => $this->akun('6-1105'),
        ], $this->akun('2-1101'));
    }

    private function tanggal(int $bulan, int $hari): string
    {
        return Carbon::create((int) now()->year, $bulan, $hari)->toDateString();
    }

    private function periode(int $bulan): Periode
    {
        return Periode::where('bulan', $bulan)->firstOrFail();
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }
}
