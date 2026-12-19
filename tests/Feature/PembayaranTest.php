<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Kontak;
use App\Models\Pembayaran;
use App\Models\Penjualan;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\PembayaranService;
use App\Services\PenjualanService;
use Tests\TestCase;

/**
 * Pelunasan piutang.
 *
 * Yang paling penting dibuktikan di sini: menerima pembayaran piutang TIDAK
 * menambah pendapatan. Pendapatan sudah diakui saat fakturnya diposting.
 * Mencatatnya dua kali adalah kesalahan yang paling sering merusak laporan laba
 * rugi UMKM — dan yang paling mahal, sebab PPh Final dihitung dari omzet.
 */
class PembayaranTest extends TestCase
{
    private PembayaranService $pembayaran;

    private PenjualanService $penjualan;

    private BukuBesarService $bukuBesar;

    private Kontak $pelanggan;

    private Barang $barang;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pembayaran = app(PembayaranService::class);
        $this->penjualan = app(PenjualanService::class);
        $this->bukuBesar = app(BukuBesarService::class);

        $this->pelanggan = Kontak::create(['nama' => 'Katering Bu Hasanah', 'jenis' => 'pelanggan']);

        $this->barang = Barang::create([
            'kode' => 'JS-01',
            'nama' => 'Jasa antar',
            'jenis' => Barang::JASA,
            'satuan' => 'kali',
            'harga_jual' => 100_000,
        ]);
    }

    public function test_penerimaan_piutang_tidak_menambah_pendapatan(): void
    {
        $faktur = $this->fakturKredit(1_000_000);

        $pendapatanSebelum = $this->saldo('4-1201');

        $this->pembayaran->lunasiSatu($faktur, [
            'tanggal' => now()->toDateString(),
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ]);

        $this->assertSame($pendapatanSebelum, $this->saldo('4-1201'),
            'Pelunasan piutang tidak boleh menyentuh akun pendapatan sama sekali.');

        $this->assertSame(0.0, $this->saldo('1-1301'), 'Piutang lunas.');
        $this->assertSame(1_000_000.0, $this->saldo('1-1101'), 'Uangnya masuk ke kas.');
    }

    public function test_pembayaran_sebagian_menyisakan_tagihan(): void
    {
        $faktur = $this->fakturKredit(1_000_000);

        $this->pembayaran->lunasiSatu($faktur, [
            'tanggal' => now()->toDateString(),
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'jumlah' => 400_000,
        ]);

        $faktur->refresh();

        $this->assertSame(600_000.0, $faktur->sisa());
        $this->assertSame('sebagian', $faktur->statusBayar());
        $this->assertSame(600_000.0, $this->saldo('1-1301'));
    }

    public function test_pembayaran_melebihi_sisa_tagihan_ditolak(): void
    {
        $faktur = $this->fakturKredit(500_000);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/melebihi sisa tagihannya/i');

        $this->pembayaran->buat([
            'tanggal' => now()->toDateString(),
            'arah' => Pembayaran::MASUK,
            'kontak_id' => $this->pelanggan->id,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'jumlah' => 800_000,
        ], [
            ['penjualan_id' => $faktur->id, 'jumlah' => 800_000],
        ]);
    }

    public function test_satu_pembayaran_dapat_melunasi_beberapa_faktur(): void
    {
        $a = $this->fakturKredit(300_000);
        $b = $this->fakturKredit(200_000);

        $bayar = $this->pembayaran->buat([
            'tanggal' => now()->toDateString(),
            'arah' => Pembayaran::MASUK,
            'kontak_id' => $this->pelanggan->id,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'jumlah' => 500_000,
            'metode' => 'transfer',
        ], [
            ['penjualan_id' => $a->id, 'jumlah' => 300_000],
            ['penjualan_id' => $b->id, 'jumlah' => 200_000],
        ]);

        $this->pembayaran->posting($bayar);

        $this->assertTrue($a->fresh()->lunas());
        $this->assertTrue($b->fresh()->lunas());
        $this->assertSame(0.0, $this->saldo('1-1301'));
    }

    /**
     * Uang muka pelanggan adalah keadaan yang sungguh-sungguh biasa. Menolaknya
     * hanya akan memaksa kasir memalsukan alokasi ke faktur yang belum ada.
     */
    public function test_kelebihan_uang_dibukukan_sebagai_uang_muka(): void
    {
        $faktur = $this->fakturKredit(300_000);

        $bayar = $this->pembayaran->buat([
            'tanggal' => now()->toDateString(),
            'arah' => Pembayaran::MASUK,
            'kontak_id' => $this->pelanggan->id,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'jumlah' => 500_000,
        ], [
            ['penjualan_id' => $faktur->id, 'jumlah' => 300_000],
        ]);

        $this->pembayaran->posting($bayar);

        $this->assertSame(200_000.0, $this->saldo('2-1501'),
            'Sisanya menjadi Pendapatan Diterima di Muka, bukan pendapatan.');
        $this->assertSame(500_000.0, $this->saldo('1-1101'));
        $this->assertSame(200_000.0, $bayar->fresh()->belumDialokasikan());
    }

    public function test_pembatalan_pembayaran_memulihkan_sisa_tagihan(): void
    {
        $faktur = $this->fakturKredit(1_000_000);

        $bayar = $this->pembayaran->lunasiSatu($faktur, [
            'tanggal' => now()->toDateString(),
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ]);

        $this->assertTrue($faktur->fresh()->lunas());

        $this->pembayaran->batalkan($bayar->fresh(), 'Transfer ternyata gagal masuk');

        $faktur->refresh();

        $this->assertSame(1_000_000.0, $faktur->sisa(), 'Sisa tagihan harus kembali utuh.');
        $this->assertSame(1_000_000.0, $this->saldo('1-1301'), 'Piutang hidup kembali.');
        $this->assertSame(0.0, $this->saldo('1-1101'), 'Uang keluar lagi dari kas.');
    }

    public function test_faktur_yang_belum_diposting_belum_bisa_dibayar(): void
    {
        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::KREDIT,
            'kontak_id' => $this->pelanggan->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 1, 'harga' => 100_000],
        ]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/belum diposting/i');

        $this->pembayaran->buat([
            'tanggal' => now()->toDateString(),
            'arah' => Pembayaran::MASUK,
            'kontak_id' => $this->pelanggan->id,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'jumlah' => 100_000,
        ], [
            ['penjualan_id' => $faktur->id, 'jumlah' => 100_000],
        ]);
    }

    // ---------------------------------------------------------------- bantu

    private function fakturKredit(float $nilai): Penjualan
    {
        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::KREDIT,
            'kontak_id' => $this->pelanggan->id,
            'tempo_hari' => 30,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 1, 'harga' => $nilai],
        ]);

        return $this->penjualan->posting($faktur);
    }

    private function saldo(string $kode): float
    {
        return $this->bukuBesar->saldo(Akun::where('kode', $kode)->value('id'));
    }
}
