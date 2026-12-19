<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

/**
 * Akun pengguna portal. Tinggal di basis data pusat.
 *
 * Perhatikan bahwa pengguna tidak punya "peran" tunggal: perannya melekat pada
 * usaha yang sedang dibuka, lewat tabel usaha_pengguna. Orang yang sama bisa
 * jadi pemilik di satu usaha dan sekadar pelihat di usaha lain.
 */
class User extends Authenticatable
{
    use Notifiable;

    protected $connection = 'pusat';

    protected $fillable = ['nama', 'email', 'password', 'telepon', 'foto'];

    /**
     * Menandai akun sebagai sah tanpa lewat surel pengesahan.
     *
     * RapiKas tidak memakai alur pengesahan surel: akun dibuat oleh orang yang
     * sudah memegang usahanya, atau oleh pendaftar yang langsung memakai
     * pembukuannya sendiri. Kolomnya tetap ada karena Laravel memerlukannya,
     * dan diisi lewat sini — bukan lewat fillable, supaya tidak ada permintaan
     * web yang bisa menetapkannya sendiri.
     */
    public function sahkan(): static
    {
        $this->forceFill(['email_verified_at' => now()])->save();

        return $this;
    }

    protected $hidden = ['password', 'remember_token', 'google_sub'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'terakhir_masuk_at' => 'datetime',
            'google_ditautkan_at' => 'datetime',
            'password' => 'hashed',
            'super_admin' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function usaha(): BelongsToMany
    {
        return $this->belongsToMany(Usaha::class, 'usaha_pengguna')
            ->withPivot(['peran', 'aktif', 'terakhir_dibuka_at'])
            ->withTimestamps();
    }

    /** Usaha yang benar-benar boleh dibuka orang ini saat ini. */
    public function usahaTersedia()
    {
        return $this->usaha()
            ->wherePivot('aktif', true)
            ->where('usaha.status', '!=', Usaha::NONAKTIF)
            ->whereNotNull('usaha.disiapkan_at')
            ->orderBy('usaha.nama');
    }

    /**
     * Usaha nonaktif yang boleh dinyalakan kembali oleh orang ini.
     *
     * Hanya pemiliknya. Usaha nonaktif sengaja tidak muncul di usahaTersedia(),
     * sehingga tanpa daftar tersendiri pemiliknya justru terkurung di luar
     * pembukuannya sendiri — persis keadaan yang hendak dihindari.
     */
    public function usahaNonaktif()
    {
        return $this->usaha()
            ->wherePivot('aktif', true)
            ->wherePivot('peran', 'pemilik')
            ->where('usaha.status', Usaha::NONAKTIF)
            ->whereNotNull('usaha.disiapkan_at')
            ->orderBy('usaha.nama');
    }

    public function peranDi(Usaha $usaha): ?string
    {
        return $this->usaha()->where('usaha.id', $usaha->id)->first()?->pivot->peran;
    }

    public function inisial(): string
    {
        $bagian = preg_split('/\s+/', trim($this->nama)) ?: [];

        return strtoupper(mb_substr($bagian[0] ?? '?', 0, 1).mb_substr($bagian[1] ?? '', 0, 1));
    }

    /**
     * Alamat foto profil, atau null bila belum ada.
     *
     * Berkasnya diperiksa keberadaannya, bukan sekadar dipercaya dari kolom.
     * Cadangan basis data dan berkas unggahan dipulihkan terpisah, sehingga
     * kolom yang menunjuk berkas yang sudah tidak ada adalah keadaan yang
     * wajar terjadi - dan gambar rusak di setiap halaman jauh lebih mengganggu
     * daripada kembali ke inisial.
     */
    public function fotoUrl(): ?string
    {
        // Dibaca dari larik atributnya, bukan lewat $this->foto. Method ini
        // dipanggil tata letak pada setiap halaman, sedangkan mode ketat
        // Eloquent melempar bila atributnya tidak ikut terambil — satu kueri
        // yang memilih sebagian kolom saja akan meledakkan seluruh situs, dan
        // yang hilang cuma sebuah gambar kecil. Tidak sepadan.
        $foto = $this->getAttributes()['foto'] ?? null;

        if (! $foto) {
            return null;
        }

        $disk = Storage::disk('public');

        return $disk->exists($foto) ? $disk->url($foto) : null;
    }
}
