<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Kontak;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Models\TransaksiKas;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\KasService;
use App\Services\PembayaranService;
use App\Services\PembelianService;
use App\Services\PenjualanService;
use App\Services\PersediaanService;
use Tests\TestCase;

/**
 * Penjualan: jurnal, harga pokok, dan stok.
 *
 * Yang diuji terutama pasangan jurnal harga pokok — Dr HPP, Cr Persediaan.
 * Pasangan itulah yang paling sering hilang pada pembukuan UMKM yang dikerjakan
 * manual, dan tanpanya laba yang dilaporkan selalu terlalu besar.
 */
class PenjualanTest extends TestCase
{
    private PenjualanService $penjualan;

    private PersediaanService $persediaan;

    private BukuBesarService $bukuBesar;

    private Barang $barang;

    protected function setUp(): void
    {
        parent::setUp();

        $this->penjualan = app(PenjualanService::class);
        $this->persediaan = app(PersediaanService::class);
        $this->bukuBesar = app(BukuBesarService::class);

        $this->barang = Barang::create([
            'kode' => 'BRG-01',
            'nama' => 'Jeruk Medan',
            'jenis' => Barang::BARANG,
            'satuan' => 'kg',
            'harga_jual' => 18_000,
        ]);

        /*
         * Stok disiapkan lewat pembelian sungguhan, bukan lewat
         * PersediaanService::masuk() langsung.
         *
         * Sebabnya penting: masuk() hanya menulis kartu stok, sedangkan jurnal
         * persediaannya dibentuk oleh PembelianService. Menyiapkan stok tanpa
         * pembeliannya akan membuat kartu stok berisi tetapi akun Persediaan di
         * buku besar tetap nol — persis keadaan yang seharusnya tidak boleh ada,
         * dan yang tidak boleh dipakai sebagai titik awal pengujian.
         */
        app(KasService::class)->posting(
            app(KasService::class)->buat([
                'tanggal' => now()->toDateString(),
                'jenis' => TransaksiKas::MASUK,
                'akun_kas_id' => $this->kas()->id,
                'akun_lawan_id' => Akun::where('kode', '3-1101')->value('id'),
                'jumlah' => 5_000_000,
                'keterangan' => 'Modal awal untuk pengujian',
            ])
        );

        $kulakan = app(PembelianService::class);

        $kulakan->posting($kulakan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Pembelian::TUNAI,
            'akun_kas_id' => $this->kas()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 100, 'harga' => 12_000],
        ]));

        $this->barang->refresh();
    }

    /** Saldo kas sesudah modal masuk dan kulakan, sebelum penjualan apa pun. */
    private const KAS_AWAL = 3_800_000.0;

    public function test_penjualan_tunai_membentuk_jurnal_lengkap_berikut_harga_pokok(): void
    {
        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => $this->kas()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 10, 'harga' => 18_000],
        ]);

        $this->penjualan->posting($faktur);
        $faktur->refresh();

        $this->assertSame('180000.00', $faktur->total);
        $this->assertSame('120000.00', $faktur->total_hpp, 'Harga pokok 10 kg × Rp12.000.');

        // Empat sisi yang harus terbentuk sekaligus.
        $this->assertSame(self::KAS_AWAL + 180_000.0, $this->saldo('1-1101'), 'Kas bertambah sebesar nilai penjualan.');
        $this->assertSame(180_000.0, $this->saldo('4-1101'), 'Pendapatan penjualan diakui.');
        $this->assertSame(120_000.0, $this->saldo('5-1101'), 'Harga pokok penjualan dibebankan.');
        $this->assertSame(1_080_000.0, $this->saldo('1-1401'), 'Persediaan berkurang sebesar harga pokoknya.');

        $this->assertTrue($faktur->jurnal->seimbang());
    }

    public function test_penjualan_kredit_menimbulkan_piutang_bukan_kas(): void
    {
        $pelanggan = Kontak::create(['nama' => 'Katering Bu Hasanah', 'jenis' => 'pelanggan']);

        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::KREDIT,
            'kontak_id' => $pelanggan->id,
            'tempo_hari' => 30,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 5, 'harga' => 20_000],
        ]);

        $this->penjualan->posting($faktur);
        $faktur->refresh();

        $this->assertSame(100_000.0, $this->saldo('1-1301'), 'Piutang usaha bertambah.');
        $this->assertSame(self::KAS_AWAL, $this->saldo('1-1101'), 'Kas belum boleh bergerak sama sekali.');
        $this->assertSame(100_000.0, $faktur->sisa());
        $this->assertNotNull($faktur->jatuh_tempo);
    }

    public function test_penjualan_kredit_tanpa_pelanggan_ditolak(): void
    {
        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::KREDIT,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 1, 'harga' => 18_000],
        ]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/piutang harus ada yang menanggung/i');

        $this->penjualan->posting($faktur);
    }

    public function test_penjualan_melebihi_stok_ditolak(): void
    {
        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => $this->kas()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 500, 'harga' => 18_000],
        ]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/tidak mencukupi/i');

        $this->penjualan->posting($faktur);
    }

    public function test_faktur_draf_belum_mengurangi_stok(): void
    {
        $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => $this->kas()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 10, 'harga' => 18_000],
        ]);

        $this->assertSame('100.0000', $this->barang->fresh()->stok,
            'Stok baru berkurang saat faktur diposting, bukan saat disimpan.');
    }

    public function test_pembatalan_mengembalikan_stok_dan_membatalkan_jurnal(): void
    {
        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => $this->kas()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 10, 'harga' => 18_000],
        ]);

        $this->penjualan->posting($faktur);
        $this->assertSame('90.0000', $this->barang->fresh()->stok);

        $this->penjualan->batalkan($faktur->fresh(), 'Pembeli membatalkan pesanan');

        $this->assertSame('100.0000', $this->barang->fresh()->stok, 'Stok harus kembali seperti semula.');
        $this->assertSame(0.0, $this->saldo('4-1101'), 'Pendapatan harus ikut hilang.');
        $this->assertSame(0.0, $this->saldo('5-1101'), 'Harga pokok harus ikut hilang.');
        $this->assertSame(1_200_000.0, $this->saldo('1-1401'), 'Nilai persediaan kembali utuh.');
    }

    public function test_faktur_yang_sudah_dibayar_tidak_dapat_dibatalkan(): void
    {
        $pelanggan = Kontak::create(['nama' => 'Pelanggan Uji', 'jenis' => 'pelanggan']);

        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::KREDIT,
            'kontak_id' => $pelanggan->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 5, 'harga' => 20_000],
        ]);

        $this->penjualan->posting($faktur);

        app(PembayaranService::class)->lunasiSatu($faktur->fresh(), [
            'tanggal' => now()->toDateString(),
            'akun_kas_id' => $this->kas()->id,
            'jumlah' => 50_000,
        ]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah menerima pembayaran/i');

        $this->penjualan->batalkan($faktur->fresh(), 'Coba batalkan');
    }

    /**
     * Diskon faktur tidak boleh dipotong langsung dari akun Penjualan.
     *
     * Kalau dipotong, omzet yang tercatat menjadi lebih kecil daripada yang
     * sebenarnya terjadi — dan omzet itulah dasar PPh Final 0,5%.
     */
    public function test_diskon_faktur_dibukukan_terpisah_sebagai_potongan_penjualan(): void
    {
        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => $this->kas()->id,
            'diskon' => 20_000,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 10, 'harga' => 18_000],
        ]);

        $this->penjualan->posting($faktur);

        $this->assertSame(180_000.0, $this->saldo('4-1101'), 'Penjualan tetap dicatat pada harga sebelum diskon.');
        $this->assertSame(20_000.0, $this->saldo('4-1103'), 'Diskon masuk akun Potongan Penjualan.');
        $this->assertSame(self::KAS_AWAL + 160_000.0, $this->saldo('1-1101'), 'Kas yang diterima sudah dikurangi diskon.');
    }

    public function test_jasa_tidak_membentuk_harga_pokok(): void
    {
        $jasa = Barang::create([
            'kode' => 'JS-01',
            'nama' => 'Ongkos antar',
            'jenis' => Barang::JASA,
            'satuan' => 'kali',
            'harga_jual' => 25_000,
        ]);

        $faktur = $this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => $this->kas()->id,
        ], [
            ['barang_id' => $jasa->id, 'qty' => 2, 'harga' => 25_000],
        ]);

        $this->penjualan->posting($faktur);

        $this->assertSame('0.00', $faktur->fresh()->total_hpp);
        $this->assertSame(0.0, $this->saldo('5-1101'));
        $this->assertSame(1_200_000.0, $this->saldo('1-1401'), 'Persediaan tidak boleh tersentuh oleh penjualan jasa.');
    }

    // ---------------------------------------------------------------- bantu

    private function kas(): AkunKas
    {
        return AkunKas::firstOrFail();
    }

    private function saldo(string $kode): float
    {
        return $this->bukuBesar->saldo(Akun::where('kode', $kode)->value('id'));
    }
}
