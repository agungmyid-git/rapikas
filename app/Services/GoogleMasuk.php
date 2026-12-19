<?php

namespace App\Services;

use App\Services\GoogleDrive\KlienDrive;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * "Masuk dengan Google" (OpenID Connect) untuk akun yang sudah ada.
 *
 * Memakai klien OAuth yang sama dengan Salinan ke Drive, tetapi izinnya hanya
 * openid + email: RapiKas cukup tahu akun Google mana yang sedang masuk.
 * Tidak ada token yang disimpan — sesudah identitasnya terbaca, urusan dengan
 * Google selesai.
 *
 * Identitas dibaca dari endpoint userinfo memakai token akses yang baru saja
 * diterima langsung dari Google lewat TLS, sehingga tanda tangan id_token
 * tidak perlu diperiksa sendiri.
 */
class GoogleMasuk
{
    private const OTORISASI = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const INFO = 'https://openidconnect.googleapis.com/v1/userinfo';

    public static function aktif(): bool
    {
        return KlienDrive::aktif();
    }

    public function urlIzin(string $state): string
    {
        return self::OTORISASI.'?'.http_build_query([
            'client_id' => config('services.google_drive.client_id'),
            'redirect_uri' => $this->alamatKembali(),
            'response_type' => 'code',
            'scope' => 'openid email',
            // Selalu tampilkan pemilih akun: orang yang memakai beberapa akun
            // Google harus bisa memilih, bukan otomatis memakai yang terbuka.
            'prompt' => 'select_account',
            'state' => $state,
        ]);
    }

    /**
     * Menukar kode menjadi identitas Google.
     *
     * @return array{sub: string, email: ?string}
     */
    public function identitas(string $kode): array
    {
        $token = Http::asForm()->post(self::TOKEN, [
            'code' => $kode,
            'client_id' => config('services.google_drive.client_id'),
            'client_secret' => config('services.google_drive.client_secret'),
            'redirect_uri' => $this->alamatKembali(),
            'grant_type' => 'authorization_code',
        ]);

        if ($token->failed() || blank($token->json('access_token'))) {
            throw new RuntimeException('Google menolak permintaan masuk.');
        }

        $info = Http::withToken($token->json('access_token'))->get(self::INFO);

        if ($info->failed() || blank($info->json('sub'))) {
            throw new RuntimeException('Identitas akun Google tidak terbaca.');
        }

        return ['sub' => (string) $info->json('sub'), 'email' => $info->json('email')];
    }

    public function alamatKembali(): string
    {
        return route('masuk.google.kembali');
    }
}
