<?php

use App\Http\Middleware\PastikanBolehMenulis;
use App\Http\Middleware\PastikanPeran;
use App\Http\Middleware\TetapkanUsaha;
use App\Tenancy\Exceptions\UsahaTidakDipilih;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'usaha' => TetapkanUsaha::class,
            'peran' => PastikanPeran::class,
            'boleh-tulis' => PastikanBolehMenulis::class,
        ]);

        // Urutannya penting: usaha harus terpasang sebelum penulisan diperiksa,
        // karena pemeriksaannya membaca status usaha yang sedang aktif.
        $middleware->priority([
            EncryptCookies::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            Authenticate::class,
            TetapkanUsaha::class,
            PastikanBolehMenulis::class,
            PastikanPeran::class,
            SubstituteBindings::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Kueri pembukuan tanpa usaha aktif adalah salah program, bukan salah
        // pemakai. Di produksi ia diarahkan ke pemilihan usaha; di lingkungan
        // pengembangan dibiarkan meledak supaya ketahuan.
        $exceptions->render(function (UsahaTidakDipilih $e, Request $request) {
            if (app()->environment('local', 'testing')) {
                return null;
            }

            return redirect()->route('usaha.pilih')
                ->with('galat', 'Silakan pilih usaha terlebih dahulu.');
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
