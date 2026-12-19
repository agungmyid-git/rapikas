<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\CatatanCalk;
use App\Models\Kontak;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Models\Periode;
use App\Models\TahunBuku;
use App\Models\TransaksiKas;
use App\Services\BukuBesarService;
use App\Services\CalkService;
use App\Services\KasService;
use App\Services\LaporanService;
use App\Services\PembelianService;
use App\Services\PenjualanService;
use App\Services\PenyusutanService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Catatan atas Laporan Keuangan.
 *
 * Yang paling penting dijaga: jumlah tiap catatan harus sama persis dengan pos
 * yang dijelaskannya di Laporan Posisi Keuangan. Catatan yang berselisih dengan
 * laporannya bukan sekadar tidak berguna — ia menyesatkan pembacanya, dan
 * pembacanya adalah bank atau kantor pajak.
 */
class CalkTest extends TestCase
{
    private CalkService $calk;

    private LaporanService $laporan;

    private BukuBesarService $bukuBesar;

    private string $dari;

    private string $sampai;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calk = app(CalkService::class);
        $this->laporan = app(LaporanService::class);
        $this->bukuBesar = app(BukuBesarService::class);

        $tahun = TahunBuku::aktif();
        $this->dari = $tahun->tanggal_mulai->toDateString();
        $this->sampai = $tahun->tanggal_selesai->toDateString();
    }

    // ------------------------------------------------------------ kecocokan

    public function test_rincian_cocok_dengan_laporan_posisi_keuangan(): void
    {
        $this->usahaBerjalan();

        $rincian = $this->calk->rincian($this->dari, $this->sampai)->keyBy('judul');
        $posisi = $this->laporan->posisiKeuangan($this->sampai);

        $this->assertSame(
            $this->saldo('1-1401'),
            $rincian['Persediaan']->total,
            'Catatan persediaan harus sama dengan saldo akun Persediaan.',
        );

        $this->assertSame(
            $this->saldo('1-1301'),
            $rincian['Piutang Usaha']->total,
            'Catatan piutang harus sama dengan saldo akun Piutang Usaha.',
        );

        $this->assertSame(
            $this->saldo('2-1101'),
            $rincian['Utang Usaha']->total,
            'Catatan utang harus sama dengan saldo akun Utang Usaha.',
        );

        $this->assertSame(
            $posisi['total_ekuitas'],
            $rincian['Ekuitas']->total,
            'Catatan ekuitas harus sama dengan jumlah ekuitas di neraca, termasuk laba berjalan.',
        );
    }

    public function test_rincian_kas_cocok_dengan_jumlah_seluruh_tempat_uang(): void
    {
        $this->usahaBerjalan();

        $rincian = $this->calk->rincian($this->dari, $this->sampai)->keyBy('judul');

        $menurutBukuBesar = round(array_sum(
            $this->bukuBesar->saldoBanyak(AkunKas::pluck('akun_id')->all(), $this->sampai)
        ), 2);

        $this->assertSame($menurutBukuBesar, $rincian['Kas dan Setara Kas']->total);
    }

    public function test_rincian_pendapatan_cocok_dengan_laba_rugi(): void
    {
        $this->usahaBerjalan();

        $rincian = $this->calk->rincian($this->dari, $this->sampai)->keyBy('judul');
        $labaRugi = $this->laporan->labaRugi($this->dari, $this->sampai);

        $this->assertSame(
            $labaRugi['penjualan_bersih'],
            $rincian['Pendapatan']->total,
            'Catatan pendapatan harus sama dengan penjualan bersih di laporan laba rugi.',
        );

        $this->assertSame(
            $labaRugi['total_hpp'],
            $rincian['Beban Pokok Penjualan']->total,
        );
    }

    /**
     * Akun kontra harus mengurangi, bukan menambah — sama seperti di laporan
     * yang dijelaskannya. Diskon penjualan yang malah menambah pendapatan
     * pernah membuat neraca timpang; catatan tidak boleh mengulanginya.
     */
    public function test_potongan_penjualan_mengurangi_pendapatan_pada_catatan(): void
    {
        $this->modal(5_000_000);
        $jasa = $this->jasa();

        $penjualan = app(PenjualanService::class);
        $penjualan->posting($penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'diskon' => 200_000,
        ], [
            ['barang_id' => $jasa->id, 'qty' => 1, 'harga' => 1_000_000],
        ]));

        $rincian = $this->calk->rincian($this->dari, $this->sampai)->keyBy('judul');

        $this->assertSame(800_000.0, $rincian['Pendapatan']->total,
            'Rp1 juta dikurangi potongan Rp200 ribu.');

        $potongan = collect($rincian['Pendapatan']->baris)->firstWhere('nama', 'Potongan Penjualan');
        $this->assertSame(-200_000.0, $potongan->nilai, 'Akun kontra disajikan bertanda negatif.');
    }

    // ------------------------------------------------------------- penyajian

    public function test_pos_kosong_tidak_ditampilkan_dan_nomornya_tidak_melompat(): void
    {
        $this->modal(2_000_000);

        $rincian = $this->calk->rincian($this->dari, $this->sampai);

        $this->assertNull($rincian->firstWhere('judul', 'Persediaan'),
            'Usaha tanpa barang tidak perlu catatan persediaan.');
        $this->assertNull($rincian->firstWhere('judul', 'Piutang Usaha'));

        $this->assertSame(
            range(1, $rincian->count()),
            $rincian->pluck('nomor')->all(),
            'Nomor catatan harus berurut rapat, tanpa lompatan yang tak dijelaskan.',
        );
    }

    public function test_aset_tetap_disajikan_dengan_perolehan_dan_akumulasinya(): void
    {
        $this->modal(30_000_000);

        $penyusutan = app(PenyusutanService::class);
        $aset = $penyusutan->catatPerolehan([
            'kode' => 'AT-001',
            'nama' => 'Kulkas pendingin',
            'kategori' => 'Peralatan',
            'tanggal_perolehan' => Carbon::create((int) now()->year, 1, 10)->toDateString(),
            'harga_perolehan' => 24_000_000,
            'nilai_residu' => 0,
            'umur_bulan' => 48,
            'metode' => 'garis_lurus',
            'akun_aset_id' => $this->akun('1-2101'),
            'akun_akumulasi_id' => $this->akun('1-2102'),
            'akun_beban_id' => $this->akun('6-1105'),
        ], AkunKas::firstOrFail()->akun_id);

        $penyusutan->jalankan(Periode::where('bulan', 2)->firstOrFail());

        $pos = $this->calk->rincian($this->dari, $this->sampai)->firstWhere('judul', 'Aset Tetap');

        $this->assertSame('aset_tetap', $pos->bentuk);
        $this->assertSame(24_000_000.0, $pos->total_perolehan);
        $this->assertSame(500_000.0, $pos->total_akumulasi);
        $this->assertSame(23_500_000.0, $pos->total, 'Nilai tercatat = perolehan dikurangi akumulasi.');
    }

    // ------------------------------------------------------------- kebijakan

    public function test_kebijakan_menyesuaikan_profil_usaha(): void
    {
        $this->aturUsaha(['jenis_usaha' => 'jasa', 'pkp' => false]);

        $kunci = $this->calk->kebijakan()->pluck('kunci');

        $this->assertNotContains('persediaan', $kunci, 'Usaha jasa tidak punya kebijakan persediaan.');
        $this->assertNotContains('ppn', $kunci, 'Usaha non-PKP tidak memungut PPN.');
        $this->assertContains('pernyataan_kepatuhan', $kunci);
        $this->assertContains('aset_tetap', $kunci);
    }

    public function test_usaha_pkp_dan_dagang_mendapat_kebijakan_tambahannya(): void
    {
        $this->aturUsaha(['jenis_usaha' => 'dagang', 'pkp' => true, 'tarif_ppn' => 11]);

        $kebijakan = $this->calk->kebijakan()->keyBy('kunci');

        $this->assertArrayHasKey('persediaan', $kebijakan->all());
        $this->assertArrayHasKey('ppn', $kebijakan->all());
        $this->assertStringContainsString('rata-rata tertimbang', $kebijakan['persediaan']->isi);
        $this->assertStringContainsString('11%', $kebijakan['ppn']->isi);
    }

    public function test_pembebasan_lima_ratus_juta_hanya_disebut_untuk_orang_pribadi(): void
    {
        $this->aturUsaha(['bentuk_badan' => 'orang_pribadi']);
        $this->assertStringContainsString('Rp500.000.000',
            $this->calk->kebijakan()->firstWhere('kunci', 'pajak')->isi);

        $this->aturUsaha(['bentuk_badan' => 'pt']);
        $this->assertStringNotContainsString('Rp500.000.000',
            $this->calk->kebijakan()->firstWhere('kunci', 'pajak')->isi);
    }

    public function test_kebijakan_dapat_diganti_dan_dikembalikan_ke_bawaan(): void
    {
        $bawaan = $this->calk->kebijakan()->firstWhere('kunci', 'dasar_penyusunan');
        $this->assertFalse($bawaan->diubah);

        $this->calk->simpanKebijakan('dasar_penyusunan', 'Dasar Penyusunan Kami', 'Kalimat kami sendiri.');

        $sesudah = $this->calk->kebijakan()->firstWhere('kunci', 'dasar_penyusunan');
        $this->assertTrue($sesudah->diubah);
        $this->assertSame('Kalimat kami sendiri.', $sesudah->isi);
        $this->assertSame($bawaan->isi, $sesudah->baku_isi, 'Kalimat bawaannya harus tetap bisa dilihat.');

        // Dikosongkan berarti kembali memakai bawaan, bukan menjadi kosong.
        $this->calk->simpanKebijakan('dasar_penyusunan', 'Dasar Penyusunan', '');

        $pulih = $this->calk->kebijakan()->firstWhere('kunci', 'dasar_penyusunan');
        $this->assertFalse($pulih->diubah);
        $this->assertSame($bawaan->isi, $pulih->isi);
    }

    public function test_catatan_tambahan_disimpan_berurutan_dan_yang_kosong_dilewati(): void
    {
        $this->calk->simpanTambahan([
            ['judul' => 'Peristiwa setelah tanggal pelaporan', 'isi' => 'Tidak ada peristiwa penting.'],
            ['judul' => '', 'isi' => 'Tanpa judul, harus dilewati'],
            ['judul' => 'Jaminan', 'isi' => 'Kios dijaminkan atas pinjaman KUR.'],
        ]);

        $tambahan = CatatanCalk::tambahan()->get();

        $this->assertCount(2, $tambahan);
        $this->assertSame('Peristiwa setelah tanggal pelaporan', $tambahan[0]->judul);
        $this->assertSame('Jaminan', $tambahan[1]->judul);
    }

    public function test_identitas_mengambil_dari_profil_usaha(): void
    {
        $this->aturUsaha([
            'nama' => 'Warung Uji',
            'bentuk_badan' => 'cv',
            'kota' => 'Tangerang Selatan',
            'npwp' => '01.234.567.8-901.000',
        ]);

        $identitas = $this->calk->identitas();

        $this->assertSame('Warung Uji', $identitas['nama']);
        $this->assertStringContainsString('CV', $identitas['bentuk_badan']);
        $this->assertStringContainsString('Tangerang Selatan', $identitas['alamat']);
        $this->assertSame('01.234.567.8-901.000', $identitas['npwp']);
    }

    // ---------------------------------------------------------------- bantu

    /** Usaha yang sudah punya kas, piutang, utang, persediaan, dan penjualan. */
    private function usahaBerjalan(): void
    {
        $this->modal(20_000_000);

        $barang = Barang::create([
            'kode' => 'BRG-01',
            'nama' => 'Jeruk Medan',
            'jenis' => Barang::BARANG,
            'satuan' => 'kg',
            'harga_jual' => 18_000,
        ]);

        $pemasok = Kontak::create(['nama' => 'CV Sumber Tani', 'jenis' => 'pemasok']);
        $pelanggan = Kontak::create(['nama' => 'Katering Bu Hasanah', 'jenis' => 'pelanggan']);

        $pembelian = app(PembelianService::class);

        // Sebagian tunai, sebagian kredit — supaya utang usaha ada isinya.
        $pembelian->posting($pembelian->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Pembelian::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [['barang_id' => $barang->id, 'qty' => 100, 'harga' => 12_000]]));

        $pembelian->posting($pembelian->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Pembelian::KREDIT,
            'kontak_id' => $pemasok->id,
            'tempo_hari' => 14,
        ], [['barang_id' => $barang->id, 'qty' => 50, 'harga' => 13_000]]));

        $penjualan = app(PenjualanService::class);

        $penjualan->posting($penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::KREDIT,
            'kontak_id' => $pelanggan->id,
            'tempo_hari' => 30,
        ], [['barang_id' => $barang->id, 'qty' => 30, 'harga' => 18_000]]));

        $penjualan->posting($penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [['barang_id' => $barang->id, 'qty' => 20, 'harga' => 18_000]]));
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
            'keterangan' => 'Setoran modal',
        ]));
    }

    private function jasa(): Barang
    {
        return Barang::create([
            'kode' => 'JS-01',
            'nama' => 'Jasa antar',
            'jenis' => Barang::JASA,
            'satuan' => 'kali',
            'harga_jual' => 1_000_000,
        ]);
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }

    private function saldo(string $kode): float
    {
        return $this->bukuBesar->saldo($this->akun($kode), $this->sampai);
    }
}
