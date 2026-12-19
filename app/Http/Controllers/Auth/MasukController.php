<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class MasukController extends Controller
{
    public function tampil()
    {
        return view('auth.masuk');
    }

    public function proses(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [], ['email' => 'alamat surel', 'password' => 'kata sandi']);

        if (! Auth::attempt($data, $request->boolean('ingat'))) {
            // Satu pesan untuk surel yang salah maupun sandi yang salah. Pesan
            // yang membedakan keduanya memberi tahu penyerang bahwa sebuah
            // alamat surel terdaftar di sini, dan itu sudah setengah jalan.
            throw ValidationException::withMessages([
                'email' => 'Alamat surel atau kata sandi tidak cocok.',
            ]);
        }

        if (! Auth::user()->aktif) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'Akun ini sedang dinonaktifkan. Hubungi pengelola usaha Anda.',
            ]);
        }

        $request->session()->regenerate();
        Auth::user()->forceFill(['terakhir_masuk_at' => now()])->save();

        return redirect()->intended(route('usaha.pilih'));
    }

    public function keluar(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
