<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Masuk dengan Google untuk akun yang sudah ada. Google dipalsukan seluruhnya.
 */
class GoogleMasukTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google_drive.client_id' => 'klien-uji',
            'services.google_drive.client_secret' => 'rahasia-uji',
        ]);
    }

    private function palsukanGoogle(string $sub = 'sub-123', string $email = 'uji@gmail.com'): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'akses-uji']),
            'openidconnect.googleapis.com/*' => Http::response(['sub' => $sub, 'email' => $email]),
        ]);
    }

    private function kembali(array $sesi, string $state = 'benar')
    {
        return $this->withSession(['google_masuk' => $sesi + ['state' => 'benar']])
            ->get(route('masuk.google.kembali', ['state' => $state, 'code' => 'kode-uji']));
    }

    public function test_tombol_tersembunyi_tanpa_konfigurasi(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Masuk dengan Google');

        config(['services.google_drive.client_id' => null]);
        $this->get(route('login'))->assertOk()->assertDontSee('Masuk dengan Google');
        $this->post(route('masuk.google'))->assertNotFound();
    }

    public function test_tombol_masuk_mengarah_ke_google_dengan_izin_minimal(): void
    {
        $tujuan = $this->post(route('masuk.google'))->headers->get('location');

        $this->assertStringStartsWith('https://accounts.google.com/', $tujuan);
        $this->assertStringContainsString('scope=openid+email&', $tujuan);
        $this->assertStringNotContainsString('drive', $tujuan);
        $this->assertSame('masuk', session('google_masuk.tujuan'));
    }

    public function test_akun_google_yang_belum_ditautkan_tidak_bisa_masuk(): void
    {
        // Surel Google sama persis dengan akun RapiKas — tetap ditolak, karena
        // yang dicocokkan adalah tautan, bukan alamat surel.
        $this->palsukanGoogle('sub-asing', 'uji@rapikas.test');

        $this->kembali(['tujuan' => 'masuk'])
            ->assertRedirect(route('login'))->assertSessionHas('galat');
        $this->assertGuest();
    }

    public function test_akun_tertaut_bisa_masuk(): void
    {
        $this->pengguna->forceFill(['google_sub' => 'sub-123'])->save();
        $this->palsukanGoogle('sub-123');

        $this->kembali(['tujuan' => 'masuk'])->assertRedirect(route('usaha.pilih'));
        $this->assertAuthenticatedAs($this->pengguna);
        $this->assertNotNull($this->pengguna->fresh()->terakhir_masuk_at);
    }

    public function test_akun_nonaktif_ditolak_walau_tertaut(): void
    {
        $this->pengguna->forceFill(['google_sub' => 'sub-123', 'aktif' => false])->save();
        $this->palsukanGoogle('sub-123');

        $this->kembali(['tujuan' => 'masuk'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_state_palsu_ditolak_tanpa_menghubungi_google(): void
    {
        Http::fake();
        $this->pengguna->forceFill(['google_sub' => 'sub-123'])->save();

        $this->kembali(['tujuan' => 'masuk'], 'palsu')->assertRedirect(route('login'));
        Http::assertNothingSent();
        $this->assertGuest();
    }

    public function test_menautkan_butuh_kata_sandi(): void
    {
        $this->sebagai('pemilik')->post(route('profil.google.tautkan'), ['sandi_google' => 'salah'])
            ->assertSessionHas('galat');
        $this->assertNull(session('google_masuk'));

        $tujuan = $this->sebagai('pemilik')->post(route('profil.google.tautkan'), ['sandi_google' => 'rahasia-uji'])
            ->headers->get('location');
        $this->assertStringStartsWith('https://accounts.google.com/', $tujuan);
        $this->assertSame('tautkan', session('google_masuk.tujuan'));
    }

    public function test_menautkan_lalu_memutuskan(): void
    {
        $this->palsukanGoogle('sub-123', 'agung@gmail.com');

        $this->sebagai('pemilik')
            ->kembali(['tujuan' => 'tautkan', 'pengguna' => $this->pengguna->id])
            ->assertRedirect(route('profil.edit'))->assertSessionHas('pesan');

        $p = $this->pengguna->fresh();
        $this->assertSame('sub-123', $p->google_sub);
        $this->assertSame('agung@gmail.com', $p->google_email);

        $this->sebagai('pemilik')->get(route('profil.edit'))->assertSee('agung@gmail.com');

        $this->sebagai('pemilik')->delete(route('profil.google.putuskan'))->assertRedirect(route('profil.edit'));
        $this->assertNull($this->pengguna->fresh()->google_sub);
    }

    public function test_akun_google_tidak_boleh_dipakai_dua_akun(): void
    {
        User::create(['nama' => 'Lain', 'email' => 'lain@rapikas.test', 'password' => 'x-rahasia-x'])
            ->forceFill(['google_sub' => 'sub-123'])->save();
        $this->palsukanGoogle('sub-123');

        $this->sebagai('pemilik')
            ->kembali(['tujuan' => 'tautkan', 'pengguna' => $this->pengguna->id])
            ->assertRedirect(route('profil.edit'))->assertSessionHas('galat');
        $this->assertNull($this->pengguna->fresh()->google_sub);
    }

    public function test_tautan_untuk_pengguna_lain_ditolak(): void
    {
        $this->palsukanGoogle('sub-123');

        $this->sebagai('pemilik')
            ->kembali(['tujuan' => 'tautkan', 'pengguna' => $this->pengguna->id + 999])
            ->assertSessionHas('galat');
        $this->assertNull($this->pengguna->fresh()->google_sub);
    }
}
