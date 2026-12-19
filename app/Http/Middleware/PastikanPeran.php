<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi rute pada peran tertentu di dalam usaha yang sedang dibuka.
 *
 *   Route::post(...)->middleware('peran:admin,akuntan');
 *
 * Peran dibaca dari sesi, yang diisi ulang tiap permintaan oleh TetapkanUsaha.
 */
class PastikanPeran
{
    public function handle(Request $request, Closure $next, string ...$peran): Response
    {
        $sekarang = $request->session()->get('usaha_peran');

        // Pemilik selalu lolos; ia tidak perlu disebut satu per satu di rute.
        if ($sekarang === 'pemilik' || in_array($sekarang, $peran, true)) {
            return $next($request);
        }

        abort(403, 'Peran Anda pada usaha ini tidak berwenang melakukan tindakan tersebut.');
    }
}
