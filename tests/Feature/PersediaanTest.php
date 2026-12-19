<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\PembelianService;
use App\Services\PenjualanService;
use App\Services\PersediaanService;
use Tests\TestCase;

/**
 * Harga pokok rata-rata bergerak.
 *
 * SAK EMKM paragraf 9.2 membolehkan FIFO atau rata-rata tertimbang; RapiKas
 * memakai rata-rata bergerak. Yang diuji di sini adalah bahwa rata-ratanya
 * bergerak hanya saat barang masuk, bahwa biaya angkut ikut masuk ke harga
 * perolehan, dan bahwa kartu stok bisa disusun ulang menghasilkan angka yang
 * sama persis.
 */
class PersediaanTest extends TestCase
{
    private PersediaanService $persediaan;

    private PembelianService $pembelian;

    private Barang $barang;

    protected function setUp(): void
    {
        parent::setUp();

        $this->persediaan = app(PersediaanService::class);
        $this->pembelian = app(PembelianService::class);

        $this->barang = Barang::create([
            'kode' => 'BRG-01',
            'nama' => 'Jeruk Medan',
            'jenis' => Barang::BARANG,
            'satuan' => 'kg',
            'harga_jual' => 18_000,
        ]);
    }

    public function test_rata_rata_bergerak_saat_barang_masuk_dengan_harga_berbeda(): void
    {
        // 100 kg @ 12.000 lalu 100 kg @ 14.000 -> rata-rata 13.000
        $this->beli(100, 12_000);
        $this->assertSame('12000.0000', $this->barang->fresh()->hpp_rata2);

        $this->beli(100, 14_000);

        $barang = $this->barang->fresh();
        $this->assertSame('13000.0000', $barang->hpp_rata2);
        $this->assertSame('200.0000', $barang->stok);
        $this->assertSame('2600000.00', $barang->nilai_persediaan);
    }

    public function test_pengeluaran_tidak_mengubah_rata_rata(): void
    {
        $this->beli(100, 12_000);
        $this->beli(100, 14_000);

        $this->jual(50, 20_000);

        $barang = $this->barang->fresh();

        $this->assertSame('13000.0000', $barang->hpp_rata2,
            'Rata-rata hanya bergerak saat barang masuk, tidak saat keluar.');
        $this->assertSame('150.0000', $barang->stok);
        $this->assertSame('1950000.00', $barang->nilai_persediaan, '150 kg × Rp13.000.');
    }

    /**
     * SAK EMKM paragraf 9.3 memasukkan biaya pengangkutan ke dalam biaya
     * perolehan persediaan. Memisahkannya berarti harga pokok penjualan nanti
     * dihitung dari angka yang lebih rendah daripada yang sebenarnya dibayar.
     */
    public function test_ongkos_angkut_dan_diskon_masuk_ke_harga_perolehan(): void
    {
        $tagihan = $this->pembelian->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Pembelian::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'biaya_kirim' => 100_000,
            'diskon' => 50_000,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 100, 'harga' => 12_000],
        ]);

        $this->pembelian->posting($tagihan);

        $barang = $this->barang->fresh();

        // 1.200.000 − 50.000 diskon + 100.000 angkut = 1.250.000 untuk 100 kg
        $this->assertSame('1250000.00', $barang->nilai_persediaan);
        $this->assertSame('12500.0000', $barang->hpp_rata2);

        $this->assertSame(
            1_250_000.0,
            app(BukuBesarService::class)->saldo(Akun::where('kode', '1-1401')->value('id')),
            'Akun Persediaan harus memuat angka yang sama dengan kartu stok.'
        );
    }

    public function test_hitung_ulang_menghasilkan_angka_yang_sama(): void
    {
        $this->beli(100, 12_000);
        $this->beli(60, 15_000);
        $this->jual(40, 20_000);
        $this->beli(50, 13_000);
        $this->jual(30, 20_000);

        $sebelum = $this->barang->fresh()->only(['stok', 'nilai_persediaan', 'hpp_rata2']);

        $this->persediaan->hitungUlang($this->barang->fresh());

        $this->assertSame($sebelum, $this->barang->fresh()->only(['stok', 'nilai_persediaan', 'hpp_rata2']),
            'Menyusun ulang kartu stok dari awal harus menghasilkan angka yang sama persis.');
    }

    public function test_pembatalan_pembelian_menyusun_ulang_rata_rata(): void
    {
        $this->beli(100, 12_000);
        $tagihan = $this->beli(100, 20_000);

        $this->assertSame('16000.0000', $this->barang->fresh()->hpp_rata2);

        $this->pembelian->batalkan($tagihan->fresh(), 'Barang dikembalikan, nota dibatalkan pemasok');

        $barang = $this->barang->fresh();

        $this->assertSame('100.0000', $barang->stok);
        $this->assertSame('12000.0000', $barang->hpp_rata2,
            'Sesudah pembelian kedua dibatalkan, rata-rata harus kembali seperti sebelum pembelian itu.');
    }

    public function test_pembelian_tidak_dapat_dibatalkan_bila_barangnya_sudah_terjual(): void
    {
        $tagihan = $this->beli(100, 12_000);
        $this->jual(80, 20_000);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah terjual atau terpakai/i');

        $this->pembelian->batalkan($tagihan->fresh(), 'Coba batalkan');
    }

    public function test_penyesuaian_stok_menurunkan_nilai_persediaan(): void
    {
        $this->beli(100, 12_000);

        // Hitung fisik menemukan 95 kg — lima kilo susut atau hilang.
        $selisih = $this->persediaan->sesuaikan($this->barang->fresh(), now()->toDateString(), 95, 'Stok opname');

        $this->assertSame(-60_000.0, $selisih, 'Lima kilo × Rp12.000.');
        $this->assertSame('95.0000', $this->barang->fresh()->stok);
        $this->assertSame('1140000.00', $this->barang->fresh()->nilai_persediaan);
    }

    // ---------------------------------------------------------------- bantu

    private function beli(float $qty, float $harga): Pembelian
    {
        $tagihan = $this->pembelian->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Pembelian::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => $qty, 'harga' => $harga],
        ]);

        return $this->pembelian->posting($tagihan);
    }

    private function jual(float $qty, float $harga): void
    {
        $penjualan = app(PenjualanService::class);

        $faktur = $penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => $qty, 'harga' => $harga],
        ]);

        $penjualan->posting($faktur);
    }
}
