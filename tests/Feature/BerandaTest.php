<?php

namespace Tests\Feature;

use Tests\TestCase;

class BerandaTest extends TestCase
{
    public function test_tamu_melihat_halaman_muka_layanan_resmi(): void
    {
        config(['rapikas.layanan_resmi' => true, 'rapikas.pendaftaran_terbuka' => true]);

        $this->get('/')->assertOk()
            ->assertSee('Laporannya', false)
            ->assertSee(route('daftar'), false)
            ->assertSee('dikembangkan oleh', false);
    }

    public function test_pendaftaran_tertutup_mengarahkan_ke_masuk(): void
    {
        config(['rapikas.layanan_resmi' => true, 'rapikas.pendaftaran_terbuka' => false]);

        $this->get('/')->assertOk()->assertDontSee(route('daftar'), false);
    }

    public function test_pemasangan_mandiri_langsung_ke_halaman_masuk(): void
    {
        config(['rapikas.layanan_resmi' => false]);

        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_pengguna_yang_sudah_masuk_ke_daftar_usaha(): void
    {
        $this->actingAs($this->pengguna)->get('/')->assertRedirect(route('usaha.pilih'));
    }
}
