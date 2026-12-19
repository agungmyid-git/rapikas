<?php

namespace App\Providers;

use App\Tenancy\PengelolaUsaha;
use App\Tenancy\PenyediaUsaha;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu contoh untuk seluruh permintaan: kalau ada dua, koneksi tenant
        // bisa ditunjuk ke dua basis data berbeda tanpa ketahuan.
        $this->app->singleton(PengelolaUsaha::class);
        $this->app->singleton(PenyediaUsaha::class);
    }

    public function boot(): void
    {
        // Menyimpan lebih sedikit dari yang diminta lebih baik ketahuan
        // sekarang daripada muncul sebagai angka yang hilang di laporan.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        Model::unguard(false);

        Date::use(\Illuminate\Support\Carbon::class);
        Carbon::setLocale('id');

        $this->pembatas();

        // HTTPS dipaksa hanya bila alamat resminya memang https. Pemasangan
        // mandiri di laptop atau jaringan kantor berjalan di http biasa; memaksa
        // https di sana membuat setiap pengalihan (mis. sesudah masuk) mengarah
        // ke alamat yang tidak menjawab.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }

    /**
     * Pembatas laju.
     *
     * Percobaan masuk dibatasi per alamat IP dan per surel sekaligus. Membatasi
     * per IP saja bisa dilewati dari banyak jaringan; membatasi per surel saja
     * memungkinkan satu penyerang mengunci akun orang lain hanya dengan
     * mencoba-coba. Hanya POST yang dibatasi — membatasi GET berarti menghukum
     * orang yang sekadar menyegarkan halaman formulirnya.
     */
    private function pembatas(): void
    {
        RateLimiter::for('masuk', fn (Request $r) => [
            Limit::perMinute(5)->by($r->ip()),
            Limit::perMinute(5)->by(strtolower((string) $r->input('email'))),
        ]);

        // Pendaftaran usaha membuat basis data baru; ia jauh lebih mahal
        // daripada permintaan biasa dan karena itu dibatasi lebih ketat.
        RateLimiter::for('daftar', fn (Request $r) => Limit::perHour(3)->by($r->ip()));
    }
}
