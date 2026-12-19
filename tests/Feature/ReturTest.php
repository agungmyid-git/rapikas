<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Kontak;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Models\TransaksiKas;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\KasService;
use App\Services\LaporanService;
use App\Services\PembelianService;
use App\Services\PenjualanService;
use App\Services\ReturPembelianService;
use App\Services\ReturPenjualanService;
use Tests\TestCase;

/**
 * Retur penjualan dan retur pembelian.
 *
 * Dua hal yang paling mudah salah dan keduanya diuji di sini: harga pokok
 * barang yang kembali harus memakai angka saat barang itu dijual, bukan
 * rata-rata yang berlaku sekarang; dan diskon faktur harus ikut terbalik
 * secara proporsional, kalau tidak pelanggan menerima kembali lebih banyak
 * daripada yang dahulu ia bayarkan.
 */
class ReturTest extends TestCase
{
    private ReturPenjualanService $returJual;

    private ReturPembelianService $returBeli;

    private PenjualanService $penjualan;

    private PembelianService $pembelian;

    private BukuBesarService $bukuBesar;

    private Barang $barang;

    private Kontak $pelanggan;

    private Kontak $pemasok;

    protected function setUp(): void
    {
        parent::setUp();

        $this->returJual = app(ReturPenjualanService::class);
        $this->returBeli = app(ReturPembelianService::class);
        $this->penjualan = app(PenjualanService::class);
        $this->pembelian = app(PembelianService::class);
        $this->bukuBesar = app(BukuBesarService::class);

        $this->barang = Barang::create([
            'kode' => 'BRG-01',
            'nama' => 'Jeruk Medan',
            'jenis' => Barang::BARANG,
            'satuan' => 'kg',
            'harga_jual' => 18_000,
        ]);

        $this->pelanggan = Kontak::create(['nama' => 'Katering Bu Hasanah', 'jenis' => 'pelanggan']);
        $this->pemasok = Kontak::create(['nama' => 'CV Sumber Tani', 'jenis' => 'pemasok']);

        $this->modal(20_000_000);
        $this->beli(100, 12_000);
    }

    // ------------------------------------------------------- retur penjualan

    public function test_retur_kredit_memotong_piutang_dan_mengembalikan_stok(): void
    {
        $faktur = $this->jualKredit(20, 18_000);

        $this->assertSame(360_000.0, $faktur->sisa());
        $this->assertSame('80.0000', $this->barang->fresh()->stok);

        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Sebagian buah busak saat diterima',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 5]]);

        $faktur->refresh();

        $this->assertSame(90_000.0, (float) $faktur->diretur, '5 kg x Rp18.000.');
        $this->assertSame(270_000.0, $faktur->sisa(), 'Sisa tagihan berkurang sebesar nilai retur.');
        $this->assertSame(360_000.0, (float) $faktur->total, 'Total faktur tidak boleh ditulis ulang.');

        $this->assertSame('85.0000', $this->barang->fresh()->stok, 'Barang kembali ke gudang.');

        $this->assertSame(90_000.0, $this->saldo('4-1102'), 'Retur Penjualan bertambah.');
        $this->assertSame(360_000.0, $this->saldo('4-1101'), 'Akun Penjualan tidak dikurangi.');
        $this->assertSame(270_000.0, $this->saldo('1-1301'), 'Piutang berkurang.');
    }

    /**
     * Harga pokok retur harus memakai angka saat barang itu dijual.
     *
     * Pembelian sesudahnya menggeser rata-rata; memakai angka baru akan
     * mengubah laba penjualan yang sudah terlanjur dilaporkan.
     */
    public function test_harga_pokok_retur_memakai_angka_saat_barang_dijual(): void
    {
        $faktur = $this->jualKredit(20, 18_000);          // HPP saat itu Rp12.000

        // 80 kg sisa senilai Rp960.000, ditambah 100 kg senilai Rp2.000.000
        // -> Rp2.960.000 untuk 180 kg = Rp16.444,44 per kg.
        $this->beli(100, 20_000);
        $this->assertSame('16444.4444', $this->barang->fresh()->hpp_rata2);

        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Dikembalikan pelanggan',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 10]]);

        $retur = ReturPenjualan::firstOrFail();

        $this->assertSame('120000.00', $retur->total_hpp, '10 kg x Rp12.000, harga pokok saat dijual.');
        $this->assertSame(120_000.0, $this->saldo('5-1101'),
            'Rp240.000 dahulu dibebankan, Rp120.000 kembali — bukan dihitung dari rata-rata baru.');
    }

    /**
     * Diskon faktur diberikan atas seluruh belanjaan; kalau separuh barangnya
     * kembali, separuh diskonnya pun ikut batal.
     */
    public function test_diskon_faktur_ikut_terbalik_secara_proporsional(): void
    {
        $faktur = $this->penjualan->posting($this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::KREDIT,
            'kontak_id' => $this->pelanggan->id,
            'diskon' => 36_000,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 20, 'harga' => 18_000],
        ]));

        $this->assertSame(324_000.0, (float) $faktur->total, 'Rp360.000 dikurangi diskon Rp36.000.');

        // Separuh barang dikembalikan.
        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Setengahnya dikembalikan',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 10]]);

        $retur = ReturPenjualan::firstOrFail();

        $this->assertSame('162000.00', $retur->total,
            'Rp180.000 dikurangi separuh diskon Rp18.000 — bukan Rp180.000 penuh.');

        $this->assertSame(18_000.0, $this->saldo('4-1103'),
            'Potongan Penjualan tinggal separuhnya, sebab separuhnya ikut batal.');

        $this->assertSame(162_000.0, $faktur->fresh()->sisa());
    }

    public function test_retur_tunai_mengembalikan_uang_dan_bukan_memotong_tagihan(): void
    {
        $faktur = $this->penjualan->posting($this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 10, 'harga' => 18_000],
        ]));

        $kasSebelum = $this->saldo('1-1101');

        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::UANG_KEMBALI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'alasan' => 'Uang dikembalikan di kasir',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 4]]);

        $this->assertSame($kasSebelum - 72_000.0, $this->saldo('1-1101'), 'Uang keluar dari kas.');

        $faktur->refresh();
        $this->assertSame(0.0, (float) $faktur->diretur, 'Faktur tunai tidak punya tagihan untuk dipotong.');
        $this->assertSame(0.0, $faktur->sisa());
    }

    public function test_faktur_tunai_tidak_dapat_diretur_dengan_memotong_tagihan(): void
    {
        $faktur = $this->penjualan->posting($this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 10, 'harga' => 18_000],
        ]));

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/tidak ada tagihan yang bisa dipotong/i');

        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Coba potong tagihan',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 4]]);
    }

    public function test_tidak_dapat_meretur_lebih_banyak_daripada_yang_terjual(): void
    {
        $faktur = $this->jualKredit(10, 18_000);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/hanya bisa diretur sebanyak/i');

        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Kebanyakan',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 15]]);
    }

    public function test_retur_bertahap_dibatasi_sisa_yang_belum_diretur(): void
    {
        $faktur = $this->jualKredit(10, 18_000);
        $barisId = $faktur->baris->first()->id;

        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Retur pertama',
        ], [['baris_id' => $barisId, 'qty' => 6]]);

        $this->assertSame(4.0, $this->returJual->sisaDapatDiretur($faktur->fresh())[$barisId]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/hanya bisa diretur sebanyak/i');

        $this->returJual->buat($faktur->fresh(), [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Retur kedua kebanyakan',
        ], [['baris_id' => $barisId, 'qty' => 5]]);
    }

    public function test_pembatalan_retur_memulihkan_stok_dan_tagihan(): void
    {
        $faktur = $this->jualKredit(20, 18_000);

        $retur = $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Salah catat',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 5]]);

        $this->assertSame('85.0000', $this->barang->fresh()->stok);

        $this->returJual->batalkan($retur->fresh(), 'Ternyata pelanggan tidak jadi mengembalikan');

        $this->assertSame('80.0000', $this->barang->fresh()->stok, 'Stok kembali seperti sebelum retur.');
        $this->assertSame(360_000.0, $faktur->fresh()->sisa(), 'Sisa tagihan pulih.');
        $this->assertSame(0.0, $this->saldo('4-1102'), 'Akun Retur Penjualan kembali nol.');
    }

    // ------------------------------------------------------- retur pembelian

    public function test_retur_pembelian_memotong_utang_dan_mengeluarkan_stok(): void
    {
        $tagihan = $this->beliKredit(50, 13_000);

        $this->assertSame(650_000.0, $tagihan->sisa());

        $this->returBeli->buat($tagihan, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPembelian::POTONG_TAGIHAN,
            'alasan' => 'Barang tidak sesuai pesanan',
        ], [['baris_id' => $tagihan->baris->first()->id, 'qty' => 10]]);

        $tagihan->refresh();

        $this->assertSame(130_000.0, (float) $tagihan->diretur);
        $this->assertSame(520_000.0, $tagihan->sisa());
        $this->assertSame(520_000.0, $this->saldo('2-1101'), 'Utang usaha berkurang.');

        $this->assertSame('140.0000', $this->barang->fresh()->stok, '100 + 50 - 10 dikembalikan.');
    }

    /**
     * Ongkos angkut yang sudah telanjur keluar tidak ikut kembali dari pemasok.
     *
     * Selisih itu harus mendarat sebagai beban, bukan disembunyikan dengan
     * mengembalikan persediaan lebih sedikit daripada yang dahulu dicatat.
     */
    public function test_ongkos_angkut_yang_tidak_kembali_menjadi_beban(): void
    {
        $tagihan = $this->pembelian->posting($this->pembelian->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Pembelian::KREDIT,
            'kontak_id' => $this->pemasok->id,
            'biaya_kirim' => 100_000,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 100, 'harga' => 10_000],
        ]));

        // Biaya perolehan seluruhnya Rp1.100.000 untuk 100 kg -> Rp11.000/kg
        $barisId = $tagihan->baris->first()->id;
        $this->assertSame('11000.0000', $tagihan->baris->first()->hpp_satuan);

        $this->returBeli->buat($tagihan, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPembelian::POTONG_TAGIHAN,
            'alasan' => 'Sepuluh kilo dikembalikan',
        ], [['baris_id' => $barisId, 'qty' => 10]]);

        $retur = ReturPembelian::firstOrFail();

        $this->assertSame('100000.00', $retur->total, 'Pemasok hanya mengkredit harga barangnya: 10 x Rp10.000.');
        $this->assertSame('110000.00', $retur->total_hpp, 'Persediaan keluar sebesar biaya perolehannya.');

        $this->assertSame(10_000.0, $this->saldo('5-1201'),
            'Selisih Rp10.000 adalah ongkos angkut yang tidak dikembalikan pemasok.');

        $this->assertTrue($retur->jurnal->seimbang());
    }

    public function test_tidak_dapat_meretur_barang_yang_sudah_terjual(): void
    {
        $tagihan = $this->beliKredit(20, 13_000);

        // Semua stok habis terjual.
        $this->penjualan->posting($this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [
            ['barang_id' => $this->barang->id, 'qty' => 115, 'harga' => 18_000],
        ]));

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/tidak cukup untuk dikembalikan/i');

        $this->returBeli->buat($tagihan, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPembelian::POTONG_TAGIHAN,
            'alasan' => 'Coba retur',
        ], [['baris_id' => $tagihan->baris->first()->id, 'qty' => 20]]);
    }

    // ---------------------------------------------------------- keseluruhan

    public function test_buku_besar_tetap_seimbang_sesudah_kedua_jenis_retur(): void
    {
        $faktur = $this->jualKredit(20, 18_000);
        $tagihan = $this->beliKredit(30, 13_000);

        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Retur penjualan',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 5]]);

        $this->returBeli->buat($tagihan, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPembelian::POTONG_TAGIHAN,
            'alasan' => 'Retur pembelian',
        ], [['baris_id' => $tagihan->baris->first()->id, 'qty' => 8]]);

        $this->assertSame(0.0, $this->bukuBesar->selisihBukuBesar(),
            'Debit dan kredit harus tetap sama.');

        $posisi = app(LaporanService::class)->posisiKeuangan(now()->toDateString());
        $this->assertSame(0.0, $posisi['selisih'], 'Neraca harus tetap seimbang.');
    }

    public function test_piutang_menurut_faktur_cocok_dengan_buku_besar_sesudah_retur(): void
    {
        $faktur = $this->jualKredit(20, 18_000);

        $this->returJual->buat($faktur, [
            'tanggal' => now()->toDateString(),
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'alasan' => 'Retur sebagian',
        ], [['baris_id' => $faktur->baris->first()->id, 'qty' => 7]]);

        $menurutFaktur = round((float) Penjualan::diposting()
            ->where('cara_bayar', Penjualan::KREDIT)
            ->selectRaw('COALESCE(SUM(total - diretur - terbayar),0) as s')
            ->value('s'), 2);

        $this->assertSame($this->saldo('1-1301'), $menurutFaktur,
            'Daftar piutang harus sama dengan saldo akun Piutang Usaha.');
    }

    // ---------------------------------------------------------------- bantu

    // ------------------------------------------------------------ foto nota

    public function test_form_retur_menampilkan_isi_dari_foto_nota(): void
    {
        $faktur = $this->jualKredit(20, 18_000);

        $this->sebagai('kasir')->get(route('retur.jual.form', $faktur))
            ->assertOk()->assertSee('Isi dari foto nota')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false)->assertSee('Jeruk Medan');
    }

    public function test_foto_nota_retur_ikut_terlampir_dan_tampil(): void
    {
        $tagihan = $this->beliKredit(10, 12_000);

        $this->sebagai('kasir')->post(route('retur.beli.simpan', $tagihan), [
            'tanggal' => now()->toDateString(),
            'alasan' => 'Sesuai nota retur RT-01',
            'cara_kembali' => ReturPembelian::POTONG_TAGIHAN,
            'baris' => [['baris_id' => $tagihan->baris->first()->id, 'qty' => 2]],
            'bukti' => \Illuminate\Http\UploadedFile::fake()->image('nota-retur.jpg', 800, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $retur = ReturPembelian::latest('id')->firstOrFail();
        $this->assertSame(1, \App\Models\Lampiran::where('objek_jenis', 'ReturPembelian')->where('objek_id', $retur->id)->count());

        $this->sebagai('kasir')->get(route('retur.beli.show', $retur))
            ->assertOk()->assertSee('Bukti retur')->assertSee('nota-retur.jpg');

        \Illuminate\Support\Facades\File::deleteDirectory(storage_path('app/lampiran/'.$this->usaha->basis_data));
    }

    public function test_berkas_bukan_bukti_ditolak_dan_retur_tidak_tercatat(): void
    {
        $faktur = $this->jualKredit(20, 18_000);

        $this->sebagai('kasir')->post(route('retur.jual.simpan', $faktur), [
            'tanggal' => now()->toDateString(),
            'alasan' => 'Busuk',
            'cara_kembali' => ReturPenjualan::POTONG_TAGIHAN,
            'baris' => [['baris_id' => $faktur->baris->first()->id, 'qty' => 2]],
            'bukti' => \Illuminate\Http\UploadedFile::fake()->create('skrip.exe', 10),
        ])->assertSessionHasErrors('bukti');

        $this->bukaLagi();
        $this->assertSame(0, ReturPenjualan::count());
    }

    private function modal(float $jumlah): void
    {
        $kas = app(KasService::class);

        $kas->posting($kas->buat([
            'tanggal' => now()->toDateString(),
            'jenis' => TransaksiKas::MASUK,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'akun_lawan_id' => $this->akun('3-1101'),
            'jumlah' => $jumlah,
            'keterangan' => 'Modal awal',
        ]));
    }

    private function beli(float $qty, float $harga): Pembelian
    {
        return $this->pembelian->posting($this->pembelian->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Pembelian::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [['barang_id' => $this->barang->id, 'qty' => $qty, 'harga' => $harga]]));
    }

    private function beliKredit(float $qty, float $harga): Pembelian
    {
        return $this->pembelian->posting($this->pembelian->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Pembelian::KREDIT,
            'kontak_id' => $this->pemasok->id,
            'tempo_hari' => 14,
        ], [['barang_id' => $this->barang->id, 'qty' => $qty, 'harga' => $harga]]))->load('baris');
    }

    private function jualKredit(float $qty, float $harga): Penjualan
    {
        return $this->penjualan->posting($this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::KREDIT,
            'kontak_id' => $this->pelanggan->id,
            'tempo_hari' => 30,
        ], [['barang_id' => $this->barang->id, 'qty' => $qty, 'harga' => $harga]]))->load('baris');
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }

    private function saldo(string $kode): float
    {
        return $this->bukuBesar->saldo($this->akun($kode));
    }
}
