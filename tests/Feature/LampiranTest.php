<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\TransaksiKas;
use App\Models\Usaha;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\KasService;
use App\Services\LampiranService;
use App\Tenancy\Exceptions\UsahaTidakDipilih;
use App\Tenancy\PengelolaUsaha;
use App\Tenancy\PenyediaUsaha;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Lampiran bukti transaksi.
 *
 * Yang paling penting dibuktikan di sini adalah pemisahannya. Berkas lampiran
 * memuat urusan dagang orang — harga beli, nama pelanggan, nomor rekening — dan
 * pemisahannya harus sekuat pemisahan basis datanya: bukan disaring, melainkan
 * memang tidak terjangkau.
 */
class LampiranTest extends TestCase
{
    private LampiranService $lampiran;

    private TransaksiKas $transaksi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lampiran = app(LampiranService::class);
        $this->transaksi = $this->transaksiKas();
    }

    protected function tearDown(): void
    {
        // Berkas uji tinggal di cakram sungguhan, bukan di penyimpanan palsu:
        // yang diuji justru letak berkasnya, dan penyimpanan palsu akan
        // menyembunyikan persoalan yang dicari.
        File::deleteDirectory(storage_path('app/lampiran/'.$this->usaha->basis_data));

        parent::tearDown();
    }

    // ---------------------------------------------------------------- unggah

    public function test_lampiran_tersimpan_di_direktori_milik_usahanya(): void
    {
        $lampiran = $this->lampiran->unggah($this->transaksi, $this->foto('nota-warung.jpg'));

        $this->assertSame('TransaksiKas', $lampiran->objek_jenis);
        $this->assertSame($this->transaksi->id, $lampiran->objek_id);
        $this->assertSame('nota-warung.jpg', $lampiran->nama_berkas);

        $akar = app(PengelolaUsaha::class)->akarLampiran($this->usaha);

        $this->assertFileExists($akar.'/'.$lampiran->jalur);
        $this->assertStringContainsString($this->usaha->basis_data, $akar,
            'Direktorinya harus dinamai menurut basis data usahanya.');
    }

    /**
     * Nama berkas dari luar tidak dipakai sebagai jalur.
     *
     * Nama unggahan bisa memuat jalur, huruf yang tidak sah di sistem berkas,
     * atau menabrak berkas lain yang kebetulan bernama sama.
     */
    public function test_nama_unggahan_tidak_menentukan_jalur_berkasnya(): void
    {
        $lampiran = $this->lampiran->unggah(
            $this->transaksi,
            $this->foto('../../../etc/nota jahat*.jpg'),
        );

        $this->assertStringNotContainsString('..', $lampiran->jalur);
        $this->assertStringNotContainsString('*', $lampiran->jalur);
        $this->assertMatchesRegularExpression('#^\d{4}/TransaksiKas/[0-9a-f-]{36}\.jpg$#', $lampiran->jalur);
    }

    public function test_jenis_berkas_yang_bukan_bukti_ditolak(): void
    {
        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/hanya boleh berupa foto/i');

        $this->lampiran->unggah($this->transaksi, UploadedFile::fake()->create('pembukuan.xlsx', 20));
    }

    public function test_berkas_yang_terlalu_besar_ditolak(): void
    {
        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/terlalu besar/i');

        // 6 MB, di atas batas 5 MB.
        $this->lampiran->unggah($this->transaksi, UploadedFile::fake()->create('nota.pdf', 6144, 'application/pdf'));
    }

    public function test_jumlah_lampiran_per_dokumen_dibatasi(): void
    {
        foreach (range(1, LampiranService::JUMLAH_MAKSIMUM) as $i) {
            $this->lampiran->unggah($this->transaksi, $this->foto("nota-{$i}.jpg"));
        }

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/paling banyak/i');

        $this->lampiran->unggah($this->transaksi, $this->foto('nota-kesebelas.jpg'));
    }

    public function test_dokumen_yang_tidak_menerima_lampiran_ditolak(): void
    {
        $kontak = Kontak::create(['nama' => 'Bukan dokumen', 'jenis' => 'pelanggan']);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/tidak menerima lampiran/i');

        $this->lampiran->unggah($kontak, $this->foto('nota.jpg'));
    }

    // --------------------------------------------------------------- hapus

    public function test_menghapus_lampiran_membuang_berkasnya(): void
    {
        $lampiran = $this->lampiran->unggah($this->transaksi, $this->foto('nota.jpg'));
        $berkas = app(PengelolaUsaha::class)->akarLampiran($this->usaha).'/'.$lampiran->jalur;

        $this->assertFileExists($berkas);

        $this->lampiran->hapus($lampiran);

        $this->assertNull(Lampiran::find($lampiran->id));
        $this->assertFileDoesNotExist($berkas,
            'Berkas yatim tidak bisa dilihat siapa pun lagi tetapi tetap memakan cakram.');
    }

    public function test_menghapus_draf_membuang_lampirannya(): void
    {
        $lampiran = $this->lampiran->unggah($this->transaksi, $this->foto('nota.jpg'));
        $berkas = app(PengelolaUsaha::class)->akarLampiran($this->usaha).'/'.$lampiran->jalur;

        app(KasService::class)->hapus($this->transaksi);

        $this->assertSame(0, Lampiran::count());
        $this->assertFileDoesNotExist($berkas);
    }

    /**
     * Pembatalan tidak menyentuh lampirannya. Buktinya justru masih diperlukan
     * untuk menjelaskan mengapa dokumennya dibatalkan.
     */
    public function test_pembatalan_dokumen_tidak_membuang_lampirannya(): void
    {
        $kas = app(KasService::class);
        $trx = $kas->posting($this->transaksi);

        $this->lampiran->unggah($trx, $this->foto('nota.jpg'));

        $kas->batalkan($trx->fresh(), 'Salah tempat uang');

        $this->assertSame(1, Lampiran::count());
    }

    // ------------------------------------------------------------ pemisahan

    public function test_lampiran_usaha_lain_tidak_terjangkau(): void
    {
        $this->lampiran->unggah($this->transaksi, $this->foto('nota-usaha-pertama.jpg'));

        $kedua = $this->usahaKedua();

        app(PengelolaUsaha::class)->sementara($kedua, function () {
            $this->assertSame(0, Lampiran::count(),
                'Usaha kedua tidak boleh melihat lampiran usaha pertama.');

            // Disk-nya pun harus sudah berpindah akar.
            $isi = app(LampiranService::class)->disk()->allFiles();

            $this->assertSame([], $isi, 'Direktori berkasnya harus kosong, bukan berisi berkas usaha lain.');
        });

        $this->assertSame(1, Lampiran::count(), 'Kembali ke usaha pertama, lampirannya masih ada.');

        File::deleteDirectory(app(PengelolaUsaha::class)->akarLampiran($kedua));
        app(PenyediaUsaha::class)->hapusBasisData($kedua);
        $kedua->delete();
        app(PengelolaUsaha::class)->pakai($this->usaha);
    }

    public function test_menyentuh_lampiran_tanpa_usaha_terbuka_ditolak(): void
    {
        app(PengelolaUsaha::class)->lepas();

        $this->expectException(UsahaTidakDipilih::class);

        app(LampiranService::class)->disk();
    }

    // ------------------------------------------------------------ lewat web

    public function test_unggah_lewat_web(): void
    {
        $trxId = $this->transaksi->id;

        $this->sebagai('kasir')
            ->post(route('lampiran.unggah'), [
                'objek_jenis' => 'TransaksiKas',
                'objek_id' => $trxId,
                'berkas' => $this->foto('nota-kasir.jpg'),
            ])
            ->assertRedirect();

        $this->bukaLagi();

        $this->assertSame(1, Lampiran::count());
        $this->assertSame('nota-kasir.jpg', Lampiran::first()->nama_berkas);
    }

    public function test_berkas_dilayani_lewat_controller_bukan_alamat_langsung(): void
    {
        $lampiran = $this->lampiran->unggah($this->transaksi, $this->foto('nota.jpg'));

        $balasan = $this->sebagai('pelihat')->get(route('lampiran.tampil', $lampiran));

        $balasan->assertOk();
        $balasan->assertHeader('content-type', 'image/jpeg');

        // Tidak boleh disimpan cache bersama: isinya milik satu usaha saja.
        $this->assertStringContainsString('no-store', $balasan->headers->get('cache-control'));
    }

    // ------------------------------------------------------------- enkripsi

    public function test_berkas_tersimpan_terenkripsi_dan_tampil_utuh(): void
    {
        $foto = $this->foto('nota.jpg');
        $asli = $foto->getContent();

        $lampiran = $this->lampiran->unggah($this->transaksi, $foto);
        $mentah = file_get_contents(app(PengelolaUsaha::class)->akarLampiran($this->usaha).'/'.$lampiran->jalur);

        $this->assertNotSame($asli, $mentah);
        $this->assertStringNotContainsString(substr($asli, 0, 64), $mentah,
            'Isi berkas di disk tidak boleh memuat potongan berkas aslinya.');

        $balasan = $this->sebagai('pelihat')->get(route('lampiran.tampil', $lampiran));
        $balasan->assertOk();
        $this->assertSame($asli, $balasan->getContent(), 'Yang ditampilkan harus persis berkas aslinya.');
    }

    public function test_berkas_polos_lama_tetap_terbaca(): void
    {
        $asli = $this->foto('lama.jpg')->getContent();
        $this->lampiran->disk()->put('2026/TransaksiKas/lama.jpg', $asli);
        $lampiran = Lampiran::create([
            'objek_jenis' => 'TransaksiKas', 'objek_id' => $this->transaksi->id,
            'nama_berkas' => 'lama.jpg', 'jalur' => '2026/TransaksiKas/lama.jpg',
            'tipe_mime' => 'image/jpeg', 'ukuran' => strlen($asli),
        ]);

        $balasan = $this->sebagai('pelihat')->get(route('lampiran.tampil', $lampiran));

        $balasan->assertOk();
        $this->assertSame($asli, $balasan->getContent());
    }

    public function test_pelihat_tidak_boleh_mengunggah_maupun_menghapus(): void
    {
        $lampiran = $this->lampiran->unggah($this->transaksi, $this->foto('nota.jpg'));
        $trxId = $this->transaksi->id;

        $this->sebagai('pelihat')
            ->post(route('lampiran.unggah'), [
                'objek_jenis' => 'TransaksiKas',
                'objek_id' => $trxId,
                'berkas' => $this->foto('coba.jpg'),
            ])
            ->assertForbidden();

        $this->sebagai('pelihat')
            ->delete(route('lampiran.hapus', $lampiran))
            ->assertForbidden();

        $this->bukaLagi();

        $this->assertSame(1, Lampiran::count());
    }

    public function test_hapus_lewat_web(): void
    {
        $lampiran = $this->lampiran->unggah($this->transaksi, $this->foto('nota.jpg'));

        $this->sebagai('akuntan')
            ->delete(route('lampiran.hapus', $lampiran))
            ->assertRedirect();

        $this->bukaLagi();

        $this->assertSame(0, Lampiran::count());
    }

    // ---------------------------------------------------------------- bantu

    private function transaksiKas(): TransaksiKas
    {
        return app(KasService::class)->buat([
            'tanggal' => now()->toDateString(),
            'jenis' => TransaksiKas::KELUAR,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'akun_lawan_id' => Akun::where('kode', '6-1102')->value('id'),
            'jumlah' => 250_000,
            'keterangan' => 'Bayar sewa',
        ]);
    }

    private function foto(string $nama): UploadedFile
    {
        return UploadedFile::fake()->image($nama, 400, 300);
    }

    private function usahaKedua(): Usaha
    {
        $penyedia = app(PenyediaUsaha::class);

        $usaha = Usaha::create([
            'nama' => 'Toko Uji Kedua',
            'slug' => 'toko-uji-kedua',
            'nama_pemilik' => 'Pemilik Uji',
            'jenis_usaha' => 'dagang',
            'bentuk_badan' => 'orang_pribadi',
            'basis_data' => $penyedia->namaBasisData('toko-uji-kedua'),
            'status' => Usaha::AKTIF,
        ]);

        $penyedia->sediakan($usaha);

        return $usaha->fresh();
    }
}
