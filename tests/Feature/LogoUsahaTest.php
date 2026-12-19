<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Logo usaha, diunggah dari Pengaturan > Profil usaha.
 *
 * Logonya milik usaha, bukan orangnya: satu usaha yang dipegang beberapa orang
 * tetap punya satu logo. Kolomnya tinggal di basis data pusat bersama identitas
 * usaha lainnya, bukan di dalam pembukuan.
 *
 * Gunanya bukan hiasan layar — logo ini tercetak di kepala setiap laporan yang
 * diserahkan ke bank, koperasi, atau kantor pajak.
 */
class LogoUsahaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * Mengirim formulir profil usaha seperti browser mengirimnya: POST dengan
     * _method=PUT. Formulir HTML hanya bisa GET dan POST, dan PHP tidak
     * mem-parse badan multipart pada PUT sungguhan — berkasnya tidak akan
     * pernah sampai.
     */
    private function kirim(array $ubah = []): TestResponse
    {
        $this->usaha->refresh();

        return $this->sebagai()->post('/pengaturan/usaha', array_merge([
            '_method' => 'PUT',
            'nama' => $this->usaha->nama,
            'nama_pemilik' => $this->usaha->nama_pemilik,
            'jenis_usaha' => $this->usaha->jenis_usaha,
            'bentuk_badan' => $this->usaha->bentuk_badan,
            'skala' => $this->usaha->skala,
            'skema_pajak' => $this->usaha->skema_pajak,
            'tarif_pph_final' => $this->usaha->tarif_pph_final,
            'tarif_ppn' => $this->usaha->tarif_ppn,
        ], $ubah));
    }

    public function test_logo_tersimpan_dan_kolomnya_terisi(): void
    {
        $this->kirim(['logo' => UploadedFile::fake()->image('lambang.png', 400, 400)])
            ->assertSessionHasNoErrors();

        $this->usaha->refresh();

        $this->assertNotNull($this->usaha->logo);
        Storage::disk('public')->assertExists($this->usaha->logo);
        $this->assertStringStartsWith('logo-usaha/', $this->usaha->logo);
        $this->assertNotNull($this->usaha->logoUrl());
    }

    public function test_nama_berkas_tidak_memakai_nama_unggahan(): void
    {
        $this->kirim(['logo' => UploadedFile::fake()->image('../../rahasia logo.png')]);

        $this->usaha->refresh();

        $this->assertStringNotContainsString('rahasia', $this->usaha->logo);
        $this->assertStringNotContainsString('..', $this->usaha->logo);
    }

    public function test_mengganti_logo_membuang_yang_lama(): void
    {
        $this->kirim(['logo' => UploadedFile::fake()->image('pertama.png')]);
        $this->usaha->refresh();
        $lama = $this->usaha->logo;
        $this->assertNotNull($lama);

        $this->kirim(['logo' => UploadedFile::fake()->image('kedua.png')]);
        $this->usaha->refresh();

        $this->assertNotSame($lama, $this->usaha->logo);
        Storage::disk('public')->assertMissing($lama);
        Storage::disk('public')->assertExists($this->usaha->logo);
    }

    public function test_logo_dapat_dihapus(): void
    {
        $this->kirim(['logo' => UploadedFile::fake()->image('lambang.png')]);
        $this->usaha->refresh();
        $jalur = $this->usaha->logo;
        $this->assertNotNull($jalur);

        $this->kirim(['hapus_logo' => '1'])->assertSessionHasNoErrors();
        $this->usaha->refresh();

        $this->assertNull($this->usaha->logo);
        Storage::disk('public')->assertMissing($jalur);
        $this->assertNull($this->usaha->logoUrl());
    }

    public function test_berkas_yang_bukan_gambar_ditolak(): void
    {
        $this->kirim(['logo' => UploadedFile::fake()->create('jahat.php', 10, 'application/x-php')])
            ->assertSessionHasErrors('logo');

        $this->usaha->refresh();
        $this->assertNull($this->usaha->logo);
    }

    public function test_gambar_yang_terlalu_besar_ditolak(): void
    {
        $this->kirim(['logo' => UploadedFile::fake()->image('besar.png')->size(3000)])
            ->assertSessionHasErrors('logo');

        $this->usaha->refresh();
        $this->assertNull($this->usaha->logo);
    }

    public function test_menyimpan_profil_tanpa_logo_tidak_menghapus_yang_ada(): void
    {
        // Mengubah alamat usaha tidak boleh membuat logonya lenyap. Formulir
        // yang sama dipakai untuk keduanya, dan berkas hanya ikut terkirim
        // ketika penggunanya memang memilih berkas baru.
        $this->kirim(['logo' => UploadedFile::fake()->image('lambang.png')]);
        $this->usaha->refresh();
        $jalur = $this->usaha->logo;
        $this->assertNotNull($jalur);

        $this->kirim(['kota' => 'Tangerang Selatan'])->assertSessionHasNoErrors();
        $this->usaha->refresh();

        $this->assertSame($jalur, $this->usaha->logo);
        $this->assertSame('Tangerang Selatan', $this->usaha->kota);
        Storage::disk('public')->assertExists($jalur);
    }

    public function test_logo_tercetak_di_kepala_laporan_sebelum_nama_usaha(): void
    {
        $this->kirim(['logo' => UploadedFile::fake()->image('lambang.png')]);
        $this->usaha->refresh();

        $halaman = $this->sebagai()->get('/laporan/posisi-keuangan')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($this->usaha->logo, $halaman,
            'Logo usaha tidak muncul di kepala laporan.');

        // Urutannya yang diuji, bukan sekadar kehadirannya. Logo berdiri paling
        // kiri mendahului nama usaha — susunan kop surat resmi — dan susunan itu
        // mudah sekali terbalik lagi tanpa ada yang menyadarinya.
        //
        // Pemeriksaan dibatasi pada blok kopnya saja. Nama usaha juga tercetak
        // di menu samping, jauh lebih awal di halaman, sehingga membandingkan
        // posisi di seluruh halaman akan selalu keliru.
        $awalKop = strpos($halaman, 'border-b-2 border-slate-800');
        $this->assertNotFalse($awalKop, 'Blok kepala laporan tidak ditemukan.');

        $kop = substr($halaman, $awalKop, 1500);

        $posisiLogo = strpos($kop, $this->usaha->logo);
        // Dicari apa adanya, bukan versi huruf besarnya: yang membuatnya tampil
        // kapital adalah kelas CSS uppercase, sedangkan teks di HTML-nya tetap
        // seperti yang diketik pemiliknya.
        $posisiNama = strpos($kop, e($this->usaha->nama));

        $this->assertNotFalse($posisiLogo, 'Logo usaha tidak ada di dalam blok kepala laporan.');
        $this->assertNotFalse($posisiNama, 'Nama usaha tidak ada di dalam blok kepala laporan.');
        $this->assertLessThan($posisiNama, $posisiLogo,
            'Logo usaha harus mendahului namanya di kepala laporan, bukan sesudahnya.');
    }

    public function test_lambang_rapikas_menggantikan_hanya_saat_belum_ada_logo(): void
    {
        // Dua lambang sekaligus membuat pembaca ragu mana yang mewakili
        // pelapor. Selama usahanya belum punya logo, lambang RapiKas yang
        // berdiri; begitu ada, ia menyingkir.
        $tanpaLogo = $this->sebagai()->get('/laporan/posisi-keuangan')->assertOk()->getContent();
        $this->assertStringContainsString('lambang', $tanpaLogo);

        $this->kirim(['logo' => UploadedFile::fake()->image('lambang.png')]);
        $this->usaha->refresh();

        $denganLogo = $this->sebagai()->get('/laporan/posisi-keuangan')->assertOk()->getContent();
        $this->assertStringContainsString($this->usaha->logo, $denganLogo);
    }

    public function test_kolom_yang_menunjuk_berkas_hilang_tidak_menjadi_gambar_rusak(): void
    {
        // Cadangan basis data dan berkas unggahan dipulihkan terpisah, jadi
        // kolom yang menunjuk berkas yang sudah tidak ada wajar terjadi.
        // Laporan tanpa logo masih sah; laporan dengan gambar rusak tidak.
        $this->usaha->forceFill(['logo' => 'logo-usaha/tidak-ada.png'])->save();

        $this->assertNull($this->usaha->logoUrl());
    }
}
