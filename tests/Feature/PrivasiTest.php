<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Kebijakan Privasi dan Ketentuan terbuka untuk umum, dan pendaftar wajib menyetujuinya. */
class PrivasiTest extends TestCase
{
    public function test_halaman_privasi_dan_ketentuan_terbuka_tanpa_masuk(): void
    {
        config(['rapikas.layanan_resmi' => true]);

        $this->get(route('privasi'))->assertOk()->assertSee('Prancis')->assertSee('3 × 24 jam', false);
        $this->get(route('ketentuan'))->assertOk()->assertSee('alat bantu pencatatan');
    }

    public function test_pendaftaran_tanpa_persetujuan_ditolak(): void
    {
        $this->post('/daftar', [
            'nama_usaha' => 'Warung Uji Setuju',
            'jenis_usaha' => array_key_first(\App\Models\Usaha::JENIS),
            'bentuk_badan' => array_key_first(\App\Models\Usaha::BENTUK_BADAN),
            'nama' => 'Uji',
            'email' => 'setuju@contoh.test',
            'password' => 'rahasia-panjang-1',
            'password_confirmation' => 'rahasia-panjang-1',
        ])->assertSessionHasErrors('setuju');

        $this->assertDatabaseMissing('users', ['email' => 'setuju@contoh.test'], 'pusat');
    }

    public function test_pemasangan_mandiri_tidak_memakai_janji_layanan_resmi(): void
    {
        config(['rapikas.layanan_resmi' => false]);

        $this->get(route('privasi'))->assertOk()
            ->assertSee('pemasangan mandiri')
            ->assertDontSee('Prancis')
            ->assertSee('saweria.co/agungmyid');
    }

    public function test_pendaftaran_bisa_ditutup(): void
    {
        config(['rapikas.pendaftaran_terbuka' => false]);

        $this->get('/daftar')->assertNotFound();
        $this->get(route('login'))->assertOk()->assertDontSee('Daftarkan usaha Anda');
    }

    public function test_atribusi_tampil_di_halaman_masuk(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('dikembangkan oleh', false)
            ->assertSee('https://saweria.co/agungmyid', false);
    }
}
