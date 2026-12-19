<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\TransaksiKas;
use App\Services\KasService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Formulir kas dengan foto nota: bukti ikut terlampir, dan "ingat pemasok"
 * mengusulkan akun yang terakhir dipakai. Pembacaan OCR-nya sendiri terjadi di
 * browser dan tidak diuji di sini.
 */
class FotoNotaTest extends TestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/lampiran/'.$this->usaha->basis_data));

        parent::tearDown();
    }

    private function isian(array $tambahan = []): array
    {
        return array_merge([
            'jenis' => 'keluar',
            'tanggal' => '2026-12-18',
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'akun_lawan_id' => Akun::where('kode', '6-1102')->value('id'),
            'jumlah' => 1_850_000,
            'keterangan' => 'Belanja di TB Sumber Rejeki',
            'metode' => 'tunai',
        ], $tambahan);
    }

    public function test_form_kas_keluar_menampilkan_isi_dari_foto_nota(): void
    {
        $this->sebagai('kasir')->get(route('kas.form', 'keluar'))
            ->assertOk()->assertSee('Isi dari foto nota')->assertSee('name="bukti"', false);

        $this->sebagai('kasir')->get(route('kas.form', 'transfer'))
            ->assertOk()->assertSee('Isi dari foto bukti')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false);
    }

    public function test_foto_bukti_transfer_ikut_terlampir(): void
    {
        $tujuan = AkunKas::create(['nama' => 'Dompet digital', 'jenis' => 'ewallet', 'akun_id' => Akun::where('kode', '1-1201')->value('id')]);

        $this->sebagai('kasir')->post(route('kas.simpan'), [
            'jenis' => 'transfer',
            'tanggal' => '2026-12-18',
            'akun_kas_id' => AkunKas::where('id', '!=', $tujuan->id)->firstOrFail()->id,
            'akun_kas_tujuan_id' => $tujuan->id,
            'jumlah' => 500_000,
            'keterangan' => 'Pindah dana antar tempat uang',
            'metode' => 'transfer',
            'bukti' => UploadedFile::fake()->image('slip.jpg', 800, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $trx = TransaksiKas::latest('id')->firstOrFail();
        $this->assertSame('transfer', $trx->jenis);
        $this->assertSame(1, Lampiran::where('objek_jenis', 'TransaksiKas')->where('objek_id', $trx->id)->count());
    }

    public function test_foto_nota_ikut_terlampir_saat_menyimpan(): void
    {
        $this->sebagai('kasir')->post(route('kas.simpan'), $this->isian([
            'bukti' => UploadedFile::fake()->image('nota.jpg', 800, 1200),
        ]))->assertRedirect()->assertSessionMissing('galat');

        $this->bukaLagi();
        $trx = TransaksiKas::latest('id')->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'TransaksiKas')->where('objek_id', $trx->id)->count());
        $this->assertTrue($trx->sudahDiposting());
    }

    public function test_tanpa_foto_tetap_bisa_menyimpan(): void
    {
        $this->sebagai('kasir')->post(route('kas.simpan'), $this->isian())->assertRedirect();

        $this->bukaLagi();
        $this->assertSame(1, TransaksiKas::count());
        $this->assertSame(0, Lampiran::count());
    }

    public function test_berkas_bukan_bukti_ditolak_dan_transaksi_tidak_tersimpan(): void
    {
        $this->sebagai('kasir')->post(route('kas.simpan'), $this->isian([
            'bukti' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream'),
        ]))->assertSessionHasErrors('bukti');

        $this->bukaLagi();
        $this->assertSame(0, TransaksiKas::count());
    }

    public function test_akun_terakhir_per_kontak_diusulkan(): void
    {
        $pemasok = Kontak::create(['nama' => 'TB Sumber Rejeki', 'jenis' => 'pemasok']);
        $kas = app(KasService::class);
        $lama = Akun::where('kode', '6-1102')->value('id');
        $baru = Akun::where('kode', '6-1101')->value('id') ?? $lama;

        foreach ([$lama, $baru] as $akun) {
            $kas->buat($this->isian(['akun_lawan_id' => $akun, 'kontak_id' => $pemasok->id]));
        }

        $this->sebagai('kasir')->get(route('kas.form', 'keluar'))
            ->assertOk()
            ->assertSee('TB Sumber Rejeki')
            ->assertViewHas('saranAkun', fn ($saran) => ($saran[$pemasok->id] ?? null) == $baru);
    }

    // ---------------------------------------------------------- pembelian

    private function isianPembelian(array $tambahan = []): array
    {
        return array_merge([
            'tanggal' => '2026-12-18',
            'cara_bayar' => 'tunai',
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'referensi' => 'NT-00123',
            'baris' => [[
                'barang_id' => '',
                'akun_id' => Akun::where('kode', '6-1102')->value('id'),
                'deskripsi' => 'Semen',
                'qty' => 1,
                'harga' => 650_000,
                'diskon_persen' => 0,
            ]],
        ], $tambahan);
    }

    public function test_form_pembelian_menampilkan_isi_dari_foto_nota(): void
    {
        $this->sebagai('kasir')->get(route('pembelian.form'))
            ->assertOk()->assertSee('Isi dari foto nota')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false);
    }

    public function test_foto_nota_pembelian_ikut_terlampir(): void
    {
        $this->sebagai('kasir')->post(route('pembelian.simpan'), $this->isianPembelian([
            'bukti' => UploadedFile::fake()->image('faktur.jpg', 800, 1200),
        ]))->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $tagihan = \App\Models\Pembelian::latest('id')->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'Pembelian')->where('objek_id', $tagihan->id)->count());
    }

    public function test_akun_terakhir_per_pemasok_diusulkan_di_pembelian(): void
    {
        $pemasok = Kontak::create(['nama' => 'TB Sumber Rejeki', 'jenis' => 'pemasok']);
        $akun = Akun::where('kode', '6-1102')->value('id');

        app(\App\Services\PembelianService::class)->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => 'tunai',
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'kontak_id' => $pemasok->id,
        ], [['akun_id' => $akun, 'deskripsi' => 'Servis', 'qty' => 1, 'harga' => 100_000]]);

        $this->sebagai('kasir')->get(route('pembelian.form'))
            ->assertOk()
            ->assertViewHas('saranAkun', fn ($saran) => ($saran[$pemasok->id] ?? null) == $akun);
    }

    // ---------------------------------------------------------- penjualan

    private function akunPendapatan(): int
    {
        return app(\App\Services\PenjualanService::class)->akunPendapatan()->firstOrFail()->id;
    }

    public function test_form_penjualan_menampilkan_isi_dari_foto_nota(): void
    {
        $this->sebagai('kasir')->get(route('penjualan.form'))
            ->assertOk()->assertSee('Isi dari foto nota')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false);
    }

    public function test_foto_nota_penjualan_ikut_terlampir(): void
    {
        $this->sebagai('kasir')->post(route('penjualan.simpan'), [
            'tanggal' => '2026-12-18',
            'cara_bayar' => 'tunai',
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'baris' => [[
                'barang_id' => '',
                'akun_id' => $this->akunPendapatan(),
                'deskripsi' => 'Jasa pasang',
                'qty' => 1,
                'harga' => 250_000,
                'diskon_persen' => 0,
            ]],
            'bukti' => UploadedFile::fake()->image('pesanan.jpg', 800, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $faktur = \App\Models\Penjualan::latest('id')->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'Penjualan')->where('objek_id', $faktur->id)->count());
    }

    public function test_akun_terakhir_per_pelanggan_diusulkan_di_penjualan(): void
    {
        $pelanggan = Kontak::create(['nama' => 'Bu Rina', 'jenis' => 'pelanggan']);
        $akun = $this->akunPendapatan();

        app(\App\Services\PenjualanService::class)->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => 'tunai',
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'kontak_id' => $pelanggan->id,
        ], [['akun_id' => $akun, 'deskripsi' => 'Jasa', 'qty' => 1, 'harga' => 100_000]]);

        $this->sebagai('kasir')->get(route('penjualan.form'))
            ->assertOk()
            ->assertViewHas('saranAkun', fn ($saran) => ($saran[$pelanggan->id] ?? null) == $akun);
    }

    // ------------------------------------------------------------- jurnal

    public function test_form_jurnal_menampilkan_isi_dari_foto_nota(): void
    {
        $this->sebagai('akuntan')->get(route('jurnal.form'))
            ->assertOk()->assertSee('Isi dari foto nota')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false);
    }

    public function test_foto_bukti_jurnal_ikut_terlampir_dan_tampil(): void
    {
        $this->sebagai('akuntan')->post(route('jurnal.simpan'), [
            'tanggal' => '2026-12-18',
            'jenis' => 'umum',
            'referensi' => 'KW-0099',
            'keterangan' => 'Sesuai nota TB Sumber Rejeki',
            'baris' => [
                ['akun_id' => Akun::where('kode', '6-1102')->value('id'), 'debit' => 150_000, 'kredit' => 0],
                ['akun_id' => AkunKas::firstOrFail()->akun_id, 'debit' => 0, 'kredit' => 150_000],
            ],
            'bukti' => UploadedFile::fake()->image('kuitansi.jpg', 800, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $jurnal = \App\Models\Jurnal::latest('id')->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'Jurnal')->where('objek_id', $jurnal->id)->count());

        $this->sebagai('akuntan')->get(route('jurnal.show', $jurnal))
            ->assertOk()->assertSee('Bukti jurnal')->assertSee('kuitansi.jpg');
    }

    // --------------------------------------------------------- pembayaran

    public function test_form_pembayaran_menampilkan_isi_dari_foto_nota(): void
    {
        foreach (['masuk', 'keluar'] as $arah) {
            $this->sebagai('kasir')->get(route('pembayaran.form', $arah))
                ->assertOk()->assertSee('Isi dari foto nota')->assertSee('name="bukti"', false)
                ->assertSee('multipart/form-data', false);
        }
    }

    public function test_foto_bukti_pembayaran_ikut_terlampir(): void
    {
        $this->sebagai('kasir')->post(route('pembayaran.simpan'), [
            'arah' => 'masuk',
            'tanggal' => '2026-12-18',
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'jumlah' => 500_000,
            'metode' => 'transfer',
            'referensi' => 'TRF-001',
            'bukti' => UploadedFile::fake()->image('transfer.jpg', 800, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $bayar = \App\Models\Pembayaran::latest('id')->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'Pembayaran')->where('objek_id', $bayar->id)->count());
    }

    public function test_berkas_bukan_bukti_ditolak_di_pembayaran(): void
    {
        $this->sebagai('kasir')->post(route('pembayaran.simpan'), [
            'arah' => 'masuk',
            'tanggal' => '2026-12-18',
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'jumlah' => 500_000,
            'metode' => 'tunai',
            'bukti' => UploadedFile::fake()->create('skrip.exe', 10),
        ])->assertSessionHasErrors('bukti');

        $this->bukaLagi();
        $this->assertSame(0, \App\Models\Pembayaran::count());
    }

    // ---------------------------------------------------------- aset tetap

    public function test_form_aset_menampilkan_isi_dari_foto_nota(): void
    {
        $this->sebagai('akuntan')->get(route('aset.form'))
            ->assertOk()->assertSee('Isi dari foto nota')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false);
    }

    public function test_foto_nota_aset_ikut_terlampir_dan_tampil(): void
    {
        $akunAset = Akun::detail()->where('sub_kelompok', 'aset_tetap')->where('kontra', false)->firstOrFail();
        $akunAkumulasi = Akun::detail()->where('sub_kelompok', 'aset_tetap')->where('kontra', true)->firstOrFail();

        $this->sebagai('akuntan')->post(route('aset.simpan'), [
            'nama' => 'Kulkas 2 pintu',
            'tanggal_perolehan' => '2026-12-18',
            'harga_perolehan' => 4_800_000,
            'nilai_residu' => 0,
            'umur_bulan' => 48,
            'akun_aset_id' => $akunAset->id,
            'akun_akumulasi_id' => $akunAkumulasi->id,
            'akun_beban_id' => Akun::where('kode', '6-1105')->value('id'),
            'akun_lawan_id' => AkunKas::firstOrFail()->akun_id,
            'bukti' => UploadedFile::fake()->image('faktur-kulkas.jpg', 800, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $aset = \App\Models\AsetTetap::latest('id')->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'AsetTetap')->where('objek_id', $aset->id)->count());

        $this->sebagai('akuntan')->get(route('aset.show', $aset))
            ->assertOk()->assertSee('Bukti perolehan')->assertSee('faktur-kulkas.jpg');
    }

    public function test_berkas_bukan_bukti_ditolak_dan_aset_tidak_tercatat(): void
    {
        $this->sebagai('akuntan')->post(route('aset.simpan'), [
            'nama' => 'Kulkas',
            'tanggal_perolehan' => '2026-12-18',
            'harga_perolehan' => 4_800_000,
            'umur_bulan' => 48,
            'akun_aset_id' => Akun::detail()->where('sub_kelompok', 'aset_tetap')->where('kontra', false)->value('id'),
            'akun_akumulasi_id' => Akun::detail()->where('sub_kelompok', 'aset_tetap')->where('kontra', true)->value('id'),
            'akun_beban_id' => Akun::where('kode', '6-1105')->value('id'),
            'akun_lawan_id' => AkunKas::firstOrFail()->akun_id,
            'bukti' => UploadedFile::fake()->create('skrip.exe', 10),
        ])->assertSessionHasErrors('bukti');

        $this->bukaLagi();
        $this->assertSame(0, \App\Models\AsetTetap::count());
    }

    // ------------------------------------------------------ penyesuaian stok

    private function barangBerstok(): \App\Models\Barang
    {
        $barang = \App\Models\Barang::create([
            'kode' => 'BRG-01', 'nama' => 'Jeruk Medan', 'jenis' => \App\Models\Barang::BARANG,
            'satuan' => 'kg', 'harga_jual' => 18_000,
        ]);
        $pemasok = Kontak::create(['nama' => 'CV Sumber Tani', 'jenis' => 'pemasok']);
        $beli = app(\App\Services\PembelianService::class);
        $beli->posting($beli->buat([
            'tanggal' => now()->toDateString(), 'cara_bayar' => 'kredit',
            'kontak_id' => $pemasok->id, 'tempo_hari' => 14,
        ], [['barang_id' => $barang->id, 'qty' => 50, 'harga' => 12_000]]));

        return $barang->fresh();
    }

    public function test_kartu_penyesuaian_stok_menampilkan_isi_dari_foto(): void
    {
        $barang = $this->barangBerstok();

        $this->sebagai('akuntan')->get(route('barang.show', $barang))
            ->assertOk()->assertSee('Isi dari foto lembar opname')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false);
    }

    public function test_foto_opname_terlampir_di_jurnal_penyesuaian(): void
    {
        $barang = $this->barangBerstok();

        $this->sebagai('akuntan')->post(route('barang.sesuaikan', $barang), [
            'tanggal' => now()->toDateString(),
            'qty_fisik' => 47,
            'keterangan' => 'Hasil stok opname',
            'bukti' => UploadedFile::fake()->image('opname.jpg', 800, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $jurnal = \App\Models\Jurnal::where('sumber_jenis', 'Barang')->where('sumber_id', $barang->id)->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'Jurnal')->where('objek_id', $jurnal->id)->count());
        $this->assertSame('47.0000', $barang->fresh()->stok);
    }

    public function test_berkas_bukan_bukti_ditolak_dan_stok_tidak_berubah(): void
    {
        $barang = $this->barangBerstok();

        $this->sebagai('akuntan')->post(route('barang.sesuaikan', $barang), [
            'tanggal' => now()->toDateString(),
            'qty_fisik' => 47,
            'bukti' => UploadedFile::fake()->create('skrip.exe', 10),
        ])->assertSessionHasErrors('bukti');

        $this->bukaLagi();
        $this->assertSame('50.0000', $barang->fresh()->stok);
    }

    // ----------------------------------------------------------- saldo awal

    public function test_saldo_awal_menampilkan_isi_stok_dari_foto(): void
    {
        $this->barangBerstokKosong();

        $this->sebagai('pemilik')->get(route('saldo-awal.form'))
            ->assertOk()->assertSee('Isi stok awal dari foto')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false);
    }

    public function test_foto_saldo_awal_terlampir_di_jurnal_saldo_awal(): void
    {
        $barang = $this->barangBerstokKosong();

        $this->sebagai('pemilik')->post(route('saldo-awal.simpan'), [
            'akun' => [Akun::where('kode', '1-1101')->value('id') => 2_000_000],
            'stok' => [$barang->id => ['qty' => 118, 'nilai' => 1_416_000]],
            'seimbangkan' => 1,
            'bukti' => UploadedFile::fake()->image('daftar-rak.jpg', 800, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $jurnal = \App\Models\Jurnal::latest('id')->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'Jurnal')->where('objek_id', $jurnal->id)->count());
        $this->assertSame('118.0000', $barang->fresh()->stok);
    }

    public function test_berkas_bukan_bukti_ditolak_dan_saldo_awal_tidak_tersimpan(): void
    {
        $barang = $this->barangBerstokKosong();

        $this->sebagai('pemilik')->post(route('saldo-awal.simpan'), [
            'stok' => [$barang->id => ['qty' => 118, 'nilai' => 1_416_000]],
            'bukti' => UploadedFile::fake()->create('skrip.exe', 10),
        ])->assertSessionHasErrors('bukti');

        $this->bukaLagi();
        $this->assertSame(0, \App\Models\Jurnal::count());
    }

    private function barangBerstokKosong(): \App\Models\Barang
    {
        return \App\Models\Barang::create([
            'kode' => 'BRG-01', 'nama' => 'Jeruk Medan', 'jenis' => \App\Models\Barang::BARANG,
            'satuan' => 'kg', 'harga_jual' => 18_000,
        ]);
    }

    // ---------------------------------------------------------------- barang

    private function isianBarang(array $tambahan = []): array
    {
        return array_merge([
            'kode' => 'MIE-01', 'nama' => 'Indomie Goreng', 'jenis' => 'barang',
            'satuan' => 'pcs', 'harga_jual' => 3_500, 'stok_minimum' => 0, 'aktif' => 1,
        ], $tambahan);
    }

    public function test_form_barang_menampilkan_isi_dari_foto_label(): void
    {
        $this->sebagai('admin')->get(route('barang.create'))
            ->assertOk()->assertSee('Isi dari foto label')->assertSee('name="bukti"', false)
            ->assertSee('multipart/form-data', false);
    }

    public function test_foto_barang_ikut_terlampir_dan_tampil(): void
    {
        $this->sebagai('admin')->post(route('barang.store'), $this->isianBarang([
            'bukti' => UploadedFile::fake()->image('label.jpg', 800, 1200),
        ]))->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');

        $this->bukaLagi();
        $barang = \App\Models\Barang::where('kode', 'MIE-01')->firstOrFail();
        $this->assertSame(1, Lampiran::where('objek_jenis', 'Barang')->where('objek_id', $barang->id)->count());

        $this->sebagai('admin')->get(route('barang.show', $barang))
            ->assertOk()->assertSee('Foto dan dokumen barang')->assertSee('label.jpg');
    }

    public function test_menghapus_barang_ikut_menghapus_fotonya(): void
    {
        $this->sebagai('admin')->post(route('barang.store'), $this->isianBarang([
            'bukti' => UploadedFile::fake()->image('label.jpg', 800, 1200),
        ]))->assertRedirect();

        $this->bukaLagi();
        $barang = \App\Models\Barang::where('kode', 'MIE-01')->firstOrFail();

        $this->sebagai('admin')->delete(route('barang.destroy', $barang))->assertRedirect();

        $this->bukaLagi();
        $this->assertSame(0, Lampiran::where('objek_jenis', 'Barang')->count());
    }

    public function test_berkas_bukan_bukti_ditolak_dan_barang_tidak_dibuat(): void
    {
        $this->sebagai('admin')->post(route('barang.store'), $this->isianBarang([
            'bukti' => UploadedFile::fake()->create('skrip.exe', 10),
        ]))->assertSessionHasErrors('bukti');

        $this->bukaLagi();
        $this->assertSame(0, \App\Models\Barang::where('kode', 'MIE-01')->count());
    }
}
