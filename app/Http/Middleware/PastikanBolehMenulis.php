<?php

namespace App\Http\Middleware;

use App\Tenancy\PengelolaUsaha;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menahan penulisan pada usaha yang ditangguhkan.
 *
 * Usaha yang langganannya lewat tempo tetap boleh dibaca — pemiliknya harus
 * bisa mengunduh laporan dan datanya sendiri kapan pun. Yang dihentikan hanya
 * transaksi baru.
 */
class PastikanBolehMenulis
{
    public function __construct(private PengelolaUsaha $pengelola) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $usaha = $this->pengelola->aktif();

        if ($usaha && ! $usaha->bolehMenulis()) {
            abort(403, "Pembukuan {$usaha->nama} sedang ditangguhkan. Laporan masih bisa dibuka dan diunduh, tetapi transaksi baru tidak dapat disimpan.");
        }

        return $next($request);
    }
}
