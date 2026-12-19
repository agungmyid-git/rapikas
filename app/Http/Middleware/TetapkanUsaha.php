<?php

namespace App\Http\Middleware;

use App\Models\Usaha;
use App\Tenancy\PengelolaUsaha;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membuka basis data usaha yang sedang dipilih pengguna.
 *
 * Usaha aktif disimpan di sesi, bukan di alamat URL, supaya nomor faktur atau
 * jurnal tidak bisa diintip dengan menukar angka pada alamat. Keanggotaan
 * diperiksa ulang setiap permintaan — akses yang dicabut harus langsung
 * berlaku, bukan menunggu pengguna keluar dan masuk lagi.
 *
 * Koneksi dilepas kembali setelah tanggapan dikirim. Di bawah Octane satu
 * proses melayani permintaan berturut-turut; tanpa pelepasan ini, permintaan
 * berikutnya bisa mewarisi basis data usaha sebelumnya.
 */
class TetapkanUsaha
{
    public function __construct(private PengelolaUsaha $pengelola) {}

    public function handle(Request $request, Closure $next): Response
    {
        $pengguna = Auth::user();

        if (! $pengguna) {
            return redirect()->route('login');
        }

        $usahaId = $request->session()->get('usaha_id');

        if (! $usahaId) {
            return redirect()->route('usaha.pilih');
        }

        $usaha = $pengguna->usahaTersedia()->where('usaha.id', $usahaId)->first();

        if (! $usaha) {
            $request->session()->forget(['usaha_id', 'usaha_peran']);

            return redirect()->route('usaha.pilih')
                ->with('galat', 'Usaha itu tidak lagi tersedia untuk akun Anda.');
        }

        // Peran ditaruh di sesi supaya Blade dan Gate tidak perlu menembak
        // basis data pusat di tiap pemeriksaan wewenang.
        $request->session()->put('usaha_peran', $usaha->pivot->peran);

        $this->pengelola->pakai($usaha);

        view()->share('usahaAktif', $usaha);
        view()->share('peranAktif', $usaha->pivot->peran);

        try {
            return $next($request);
        } finally {
            $this->pengelola->lepas();
        }
    }
}
