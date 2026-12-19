<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Foto profil pengguna portal.
 *
 * Fotonya milik akun, bukan milik usaha: satu orang bisa memegang beberapa
 * UMKM dan fotonya sama di semuanya. Karena itu berkasnya disimpan di disk
 * publik biasa, bukan di disk lampiran yang terpisah per usaha.
 */
class FotoProfilTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * Mengirim formulir profil persis seperti browser mengirimnya.
     *
     * POST dengan _method=PUT, bukan PUT sungguhan. Formulir HTML memang hanya
     * bisa GET dan POST, dan yang lebih menentukan: PHP tidak mem-parse badan
     * multipart pada permintaan PUT, sehingga berkasnya tidak akan pernah
     * sampai. Tes yang memakai put() akan gagal atas alasan yang tidak ada
     * hubungannya dengan kode yang diujinya.
     */
    private function kirim(array $ubah = []): TestResponse
    {
        // Dimuat ulang supaya seluruh kolomnya ikut terbawa. User::create() di
        // TestCase hanya mengisi kolom yang disebutnya, dan proyek ini
        // menyalakan mode ketat Eloquent — membaca atribut yang tidak ikut
        // terambil akan melempar. Pada permintaan web yang sesungguhnya
        // penggunanya selalu datang lengkap dari basis data, jadi ini keadaan
        // khas tes, bukan sesuatu yang perlu ditanggung kode produksi.
        $this->pengguna->refresh();

        // sebagai() membuka usaha di sesi. Halaman profil memang berada di
        // dalam grup rute usaha — bukan karena datanya milik usaha, melainkan
        // karena tata letaknya bermenu — sehingga tanpa usaha terbuka
        // permintaannya dialihkan dan controllernya tidak pernah jalan.
        return $this->sebagai()->post('/profil', array_merge([
            '_method' => 'PUT',
            'nama' => $this->pengguna->nama,
            'email' => $this->pengguna->email,
        ], $ubah));
    }

    public function test_foto_tersimpan_dan_kolomnya_terisi(): void
    {
        $this->kirim(['foto' => UploadedFile::fake()->image('saya.jpg', 300, 300)])
            ->assertSessionHasNoErrors();

        $this->pengguna->refresh();

        $this->assertNotNull($this->pengguna->foto);
        Storage::disk('public')->assertExists($this->pengguna->foto);
        $this->assertStringStartsWith('foto-profil/', $this->pengguna->foto);
    }

    public function test_nama_berkas_tidak_memakai_nama_unggahan(): void
    {
        // Nama dari luar bisa memuat jalur, huruf yang tidak sah di sistem
        // berkas, atau menabrak berkas milik orang lain yang bernama sama.
        $this->kirim(['foto' => UploadedFile::fake()->image('../../rahasia saya.jpg')]);

        $this->pengguna->refresh();

        $this->assertStringNotContainsString('rahasia', $this->pengguna->foto);
        $this->assertStringNotContainsString('..', $this->pengguna->foto);
    }

    public function test_mengganti_foto_membuang_yang_lama(): void
    {
        $this->kirim(['foto' => UploadedFile::fake()->image('pertama.jpg')]);
        $this->pengguna->refresh();
        $lama = $this->pengguna->foto;

        $this->kirim(['foto' => UploadedFile::fake()->image('kedua.jpg')]);
        $this->pengguna->refresh();

        $this->assertNotSame($lama, $this->pengguna->foto);
        Storage::disk('public')->assertMissing($lama);
        Storage::disk('public')->assertExists($this->pengguna->foto);
    }

    public function test_foto_dapat_dihapus_dan_kembali_ke_inisial(): void
    {
        $this->kirim(['foto' => UploadedFile::fake()->image('saya.jpg')]);
        $this->pengguna->refresh();
        $jalur = $this->pengguna->foto;

        $this->kirim(['hapus_foto' => '1'])->assertSessionHasNoErrors();
        $this->pengguna->refresh();

        $this->assertNull($this->pengguna->foto);
        Storage::disk('public')->assertMissing($jalur);
        $this->assertNull($this->pengguna->fotoUrl());
    }

    public function test_berkas_yang_bukan_gambar_ditolak(): void
    {
        $this->kirim(['foto' => UploadedFile::fake()->create('jahat.php', 10, 'application/x-php')])
            ->assertSessionHasErrors('foto');

        $this->pengguna->refresh();
        $this->assertNull($this->pengguna->foto);
    }

    public function test_gambar_yang_terlalu_besar_ditolak(): void
    {
        $this->kirim(['foto' => UploadedFile::fake()->image('besar.jpg')->size(3000)])
            ->assertSessionHasErrors('foto');

        $this->pengguna->refresh();
        $this->assertNull($this->pengguna->foto);
    }

    public function test_menyimpan_profil_tanpa_foto_tidak_menghapus_yang_ada(): void
    {
        // Mengubah nomor HP tidak boleh membuat foto lenyap. Formulir yang
        // sama dipakai untuk keduanya, dan berkas hanya ikut terkirim ketika
        // penggunanya memang memilih berkas baru.
        $this->kirim(['foto' => UploadedFile::fake()->image('saya.jpg')]);
        $this->pengguna->refresh();
        $jalur = $this->pengguna->foto;

        $this->kirim(['telepon' => '08123456789'])->assertSessionHasNoErrors();
        $this->pengguna->refresh();

        $this->assertSame($jalur, $this->pengguna->foto);
        Storage::disk('public')->assertExists($jalur);
    }

    public function test_kolom_yang_menunjuk_berkas_hilang_kembali_ke_inisial(): void
    {
        // Cadangan basis data dan berkas unggahan dipulihkan terpisah, jadi
        // kolom yang menunjuk berkas yang sudah tidak ada adalah keadaan yang
        // wajar terjadi. Yang tidak boleh adalah gambar rusak di tiap halaman.
        $this->pengguna->forceFill(['foto' => 'foto-profil/tidak-ada.jpg'])->save();

        $this->assertNull($this->pengguna->fotoUrl());
        $this->assertNotSame('', $this->pengguna->inisial());
    }
}
