<?php

namespace App\Services\GoogleDrive;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien Google OAuth + Drive v3 yang sempit: hanya yang dibutuhkan salinan data.
 *
 * Sengaja tanpa google/apiclient — paket itu sangat besar untuk lima panggilan
 * HTTP. Izin yang diminta hanya drive.file (berkas yang dibuat RapiKas sendiri)
 * ditambah email untuk menampilkan akun mana yang tersambung.
 */
class KlienDrive
{
    public const IZIN = 'https://www.googleapis.com/auth/drive.file openid email';

    private const OTORISASI = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const CABUT = 'https://oauth2.googleapis.com/revoke';

    private const INFO = 'https://openidconnect.googleapis.com/v1/userinfo';

    private const BERKAS = 'https://www.googleapis.com/drive/v3/files';

    private const UNGGAH = 'https://www.googleapis.com/upload/drive/v3/files';

    public static function aktif(): bool
    {
        return filled(config('services.google_drive.client_id'))
            && filled(config('services.google_drive.client_secret'));
    }

    public function urlIzin(string $state): string
    {
        return self::OTORISASI.'?'.http_build_query([
            'client_id' => config('services.google_drive.client_id'),
            'redirect_uri' => $this->alamatKembali(),
            'response_type' => 'code',
            'scope' => self::IZIN,
            'access_type' => 'offline',
            // Tanpa consent Google tidak selalu memberi token penyegar baru.
            'prompt' => 'consent',
            'include_granted_scopes' => 'false',
            'state' => $state,
        ]);
    }

    /**
     * Menukar kode dari Google menjadi token.
     *
     * @return array{token_penyegar: string, token_akses: string, email: ?string, izin: string}
     */
    public function tukarKode(string $kode): array
    {
        $jawab = $this->periksa(Http::asForm()->post(self::TOKEN, [
            'code' => $kode,
            'client_id' => config('services.google_drive.client_id'),
            'client_secret' => config('services.google_drive.client_secret'),
            'redirect_uri' => $this->alamatKembali(),
            'grant_type' => 'authorization_code',
        ]), 'menukar kode izin');

        if (blank($jawab['refresh_token'] ?? null)) {
            throw new GalatDrive('Google tidak memberi izin jangka panjang. Putuskan RapiKas dari akun Google Anda lalu hubungkan ulang.');
        }

        $email = Http::withToken($jawab['access_token'])->get(self::INFO)->json('email');

        return [
            'token_penyegar' => $jawab['refresh_token'],
            'token_akses' => $jawab['access_token'],
            'email' => $email,
            'izin' => (string) ($jawab['scope'] ?? ''),
        ];
    }

    public function tokenAkses(string $tokenPenyegar): string
    {
        $jawab = Http::asForm()->post(self::TOKEN, [
            'refresh_token' => $tokenPenyegar,
            'client_id' => config('services.google_drive.client_id'),
            'client_secret' => config('services.google_drive.client_secret'),
            'grant_type' => 'refresh_token',
        ]);

        if ($jawab->json('error') === 'invalid_grant') {
            throw new IzinDicabut('Izin Google Drive sudah dicabut atau kedaluwarsa. Hubungkan ulang.');
        }

        return $this->periksa($jawab, 'memperbarui izin')['access_token'];
    }

    public function buatFolder(string $token, string $nama): string
    {
        return $this->periksa(Http::withToken($token)->post(self::BERKAS.'?fields=id', [
            'name' => $nama,
            'mimeType' => 'application/vnd.google-apps.folder',
        ]), 'membuat folder')['id'];
    }

    /** Folder masih ada dan tidak di tempat sampah? */
    public function folderAda(string $token, string $id): bool
    {
        $jawab = Http::withToken($token)->get(self::BERKAS.'/'.$id, ['fields' => 'id,trashed']);

        if ($jawab->status() === 404) {
            return false;
        }

        return ! $this->periksa($jawab, 'memeriksa folder')['trashed'];
    }

    /** Mengunggah berkas lewat sesi resumable (aman untuk berkas besar). */
    public function unggah(string $token, string $folderId, string $jalur, string $nama): string
    {
        $sesi = Http::withToken($token)
            ->withHeaders([
                'X-Upload-Content-Type' => 'application/zip',
                'X-Upload-Content-Length' => (string) filesize($jalur),
            ])
            ->post(self::UNGGAH.'?uploadType=resumable&fields=id', [
                'name' => $nama,
                'parents' => [$folderId],
            ]);

        $this->periksa($sesi, 'memulai unggahan');
        $lokasi = $sesi->header('Location');

        $isi = fopen($jalur, 'r');
        try {
            $hasil = Http::withToken($token)
                ->withBody($isi, 'application/zip')
                ->timeout(600)
                ->put($lokasi);
        } finally {
            if (is_resource($isi)) {
                fclose($isi);
            }
        }

        return $this->periksa($hasil, 'mengunggah')['id'];
    }

    /** @return array<int, array{id: string, name: string}> terbaru lebih dulu */
    public function isiFolder(string $token, string $folderId): array
    {
        return $this->periksa(Http::withToken($token)->get(self::BERKAS, [
            'q' => "'{$folderId}' in parents and trashed = false and mimeType = 'application/zip'",
            'orderBy' => 'createdTime desc',
            'fields' => 'files(id,name)',
            'pageSize' => 100,
        ]), 'membaca isi folder')['files'] ?? [];
    }

    public function hapus(string $token, string $id): void
    {
        $jawab = Http::withToken($token)->delete(self::BERKAS.'/'.$id);

        if ($jawab->status() !== 404) {
            $this->periksa($jawab, 'menghapus salinan lama');
        }
    }

    /** Mencabut izin di sisi Google. Kegagalan diabaikan: yang penting token kita dibuang. */
    public function cabut(string $tokenPenyegar): void
    {
        rescue(fn () => Http::asForm()->post(self::CABUT, ['token' => $tokenPenyegar]), report: false);
    }

    public function alamatKembali(): string
    {
        return route('salinan-drive.kembali');
    }

    private function periksa(Response $jawab, string $sedang): array
    {
        if ($jawab->failed()) {
            $pesan = $jawab->json('error.message') ?? $jawab->json('error_description') ?? $jawab->json('error') ?? $jawab->status();

            throw new GalatDrive("Google Drive menolak saat {$sedang}: {$pesan}");
        }

        return $jawab->json() ?? [];
    }
}
