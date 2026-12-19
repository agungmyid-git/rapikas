<?php

namespace Tests\Feature;

use App\Models\SalinanDrive;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Salinan otomatis ke Google Drive pemilik. Google dipalsukan seluruhnya.
 */
class SalinanDriveTest extends TestCase
{
    private array $dihapus = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google_drive.client_id' => 'klien-uji',
            'services.google_drive.client_secret' => 'rahasia-uji',
        ]);
    }

    public function test_halaman_menyatakan_belum_aktif_tanpa_konfigurasi(): void
    {
        config(['services.google_drive.client_id' => null]);

        $this->sebagai('pemilik')->get(route('salinan-drive.tampil'))
            ->assertOk()->assertSee('belum diaktifkan');
    }

    public function test_hubungkan_mengarah_ke_google_dengan_izin_drive_file_saja(): void
    {
        $jawab = $this->sebagai('pemilik')->post(route('salinan-drive.hubungkan'));

        $tujuan = $jawab->headers->get('location');
        $this->assertStringStartsWith('https://accounts.google.com/', $tujuan);
        $this->assertStringContainsString(urlencode('https://www.googleapis.com/auth/drive.file'), $tujuan);
        $this->assertStringNotContainsString(urlencode('auth/drive '), $tujuan);
        $this->assertStringContainsString('access_type=offline', $tujuan);
        $this->assertNotEmpty(session('salinan_drive_state'));
    }

    public function test_state_yang_tidak_cocok_ditolak(): void
    {
        Http::fake();

        $this->sebagai('pemilik')->withSession(['salinan_drive_state' => 'benar'])
            ->get(route('salinan-drive.kembali', ['state' => 'palsu', 'code' => 'x']))
            ->assertRedirect(route('salinan-drive.tampil'));

        Http::assertNothingSent();
        $this->bukaLagi();
        $this->assertSame(0, SalinanDrive::count());
    }

    public function test_menyambung_menyimpan_token_terenkripsi_dan_mengirim_salinan_pertama(): void
    {
        $this->palsukanGoogle(jumlahDiFolder: 14);

        $this->sebagai('pemilik')->withSession(['salinan_drive_state' => 'abc'])
            ->get(route('salinan-drive.kembali', ['state' => 'abc', 'code' => 'kode-uji']))
            ->assertRedirect(route('salinan-drive.tampil'))
            ->assertSessionHas('pesan');

        $this->bukaLagi();
        $sambungan = SalinanDrive::firstOrFail();
        $this->assertSame('pemilik@gmail.test', $sambungan->email_google);
        $this->assertSame('folder-1', $sambungan->folder_id);
        $this->assertNotNull($sambungan->terakhir_berhasil_at);
        $this->assertSame('token-penyegar-uji', $sambungan->token_penyegar);

        $mentah = DB::connection('tenant')->table('salinan_drive')->value('token_penyegar');
        $this->assertStringNotContainsString('token-penyegar-uji', $mentah);

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_contains($r->url(), 'upload_id='));
        // 14 di folder, disimpan 12 → 2 tertua dibuang.
        $this->assertSame(['lama-13', 'lama-14'], $this->dihapus);
    }

    public function test_izin_drive_tidak_dicentang_ditolak(): void
    {
        $this->palsukanGoogle(izin: 'openid email');

        $this->sebagai('pemilik')->withSession(['salinan_drive_state' => 'abc'])
            ->get(route('salinan-drive.kembali', ['state' => 'abc', 'code' => 'kode-uji']))
            ->assertSessionHas('galat');

        $this->bukaLagi();
        $this->assertSame(0, SalinanDrive::count());
    }

    public function test_perintah_terjadwal_hanya_mengirim_yang_jatuh_tempo(): void
    {
        $this->palsukanGoogle();
        SalinanDrive::create(['token_penyegar' => 'token-penyegar-uji', 'folder_id' => 'folder-1',
            'frekuensi' => 'mingguan', 'terakhir_berhasil_at' => now()->subDays(2)]);

        $this->artisan('rapikas:salinan-drive')->assertSuccessful();
        Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT');

        $this->bukaLagi();
        SalinanDrive::query()->update(['terakhir_berhasil_at' => now()->subDays(8)]);

        $this->artisan('rapikas:salinan-drive')->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT');
    }

    public function test_izin_dicabut_menghapus_sambungan(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
        SalinanDrive::create(['token_penyegar' => 'mati', 'frekuensi' => 'mingguan']);

        $this->artisan('rapikas:salinan-drive')->assertFailed();

        $this->bukaLagi();
        $this->assertSame(0, SalinanDrive::count());
    }

    public function test_putuskan_mencabut_dan_menghapus(): void
    {
        Http::fake();
        SalinanDrive::create(['token_penyegar' => 'token-penyegar-uji', 'frekuensi' => 'mingguan']);

        $this->sebagai('pemilik')->delete(route('salinan-drive.putuskan'))->assertRedirect();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2.googleapis.com/revoke'));
        $this->bukaLagi();
        $this->assertSame(0, SalinanDrive::count());
    }

    public function test_selain_pemilik_ditolak(): void
    {
        foreach (['admin', 'akuntan', 'kasir', 'pelihat'] as $peran) {
            $this->sebagai($peran)->get(route('salinan-drive.tampil'))->assertForbidden();
            $this->sebagai($peran)->post(route('salinan-drive.hubungkan'))->assertForbidden();
        }
    }

    public function test_token_tidak_ikut_dalam_unduh_semua_data(): void
    {
        SalinanDrive::create(['token_penyegar' => 'token-penyegar-uji', 'frekuensi' => 'mingguan']);

        $jawab = $this->sebagai('pemilik')->post(route('unduh-data.unduh'));
        $zip = new \ZipArchive;
        $zip->open($jawab->getFile()->getPathname());

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertStringNotContainsString('salinan_drive', $zip->getNameIndex($i));
        }
    }

    // ---------------------------------------------------------------- bantu

    private function palsukanGoogle(int $jumlahDiFolder = 1, string $izin = 'https://www.googleapis.com/auth/drive.file openid email'): void
    {
        $this->dihapus = [];

        Http::fake(function (Request $r) use ($jumlahDiFolder, $izin) {
            $url = $r->url();

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'akses', 'refresh_token' => 'token-penyegar-uji', 'scope' => $izin]);
            }
            if (str_contains($url, 'oauth2.googleapis.com/revoke')) {
                return Http::response();
            }
            if (str_contains($url, 'userinfo')) {
                return Http::response(['email' => 'pemilik@gmail.test']);
            }
            if (str_contains($url, 'upload/drive/v3/files') && $r->method() === 'POST') {
                return Http::response([], 200, ['Location' => 'https://www.googleapis.com/upload/drive/v3/files?upload_id=u1']);
            }
            if ($r->method() === 'PUT') {
                return Http::response(['id' => 'berkas-baru']);
            }
            if ($r->method() === 'DELETE') {
                $this->dihapus[] = basename(parse_url($url, PHP_URL_PATH));

                return Http::response(null, 204);
            }
            if (str_contains($url, 'drive/v3/files/folder-1')) {
                return Http::response(['id' => 'folder-1', 'trashed' => false]);
            }
            if ($r->method() === 'POST' && str_contains($url, 'drive/v3/files')) {
                return Http::response(['id' => 'folder-1']);
            }
            if ($r->method() === 'GET' && str_contains($url, 'drive/v3/files')) {
                return Http::response(['files' => collect(range(1, $jumlahDiFolder))
                    ->map(fn ($i) => ['id' => "lama-$i", 'name' => "salinan-$i.zip"])->all()]);
            }

            return Http::response(['error' => ['message' => "tak terduga: {$r->method()} $url"]], 500);
        });
    }

    public function test_frekuensi_harian_jatuh_tempo_setiap_hari(): void
    {
        $s = new SalinanDrive(['frekuensi' => 'harian', 'terakhir_berhasil_at' => now()->subHours(23)->subMinutes(10)]);
        $this->assertTrue($s->jatuhTempo(), 'jadwal yang bergeser beberapa menit tetap terkirim');

        $s->terakhir_berhasil_at = now()->subHours(12);
        $this->assertFalse($s->jatuhTempo());
    }
}
