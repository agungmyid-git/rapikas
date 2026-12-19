<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GoogleMasuk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Masuk dengan Google untuk akun yang SUDAH ADA.
 *
 * Akun Google tidak pernah membuat akun RapiKas baru, dan tidak pernah
 * dicocokkan lewat alamat surel. Pengguna lebih dulu menautkannya sendiri dari
 * halaman Profil (dengan kata sandi), dan sesudah itu boleh masuk dengan akun
 * Google tersebut. Tautan bisa diputus atau diganti kapan saja.
 *
 * Satu alamat kembali melayani dua tujuan (masuk dan menautkan), supaya
 * pengelola portal cukup mendaftarkan satu redirect URI di Google.
 */
class GoogleMasukController extends Controller
{
    private const SESI = 'google_masuk';

    public function __construct(private GoogleMasuk $google) {}

    /** Tombol "Masuk dengan Google" di halaman masuk. */
    public function arahkan(Request $request)
    {
        abort_unless(GoogleMasuk::aktif(), 404);

        return $this->keGoogle($request, ['tujuan' => 'masuk']);
    }

    /** Profil › Tautkan akun Google. Kata sandi diminta, seperti mengganti sandi. */
    public function tautkan(Request $request)
    {
        abort_unless(GoogleMasuk::aktif(), 404);

        $request->validate(['sandi_google' => ['required', 'string']], [], ['sandi_google' => 'kata sandi']);

        // Tanpa ini, siapa pun yang menemukan perangkat yang ditinggal terbuka
        // bisa menautkan akun Google-nya sendiri dan memegang jalan masuk
        // permanen ke akun ini.
        if (! Hash::check($request->input('sandi_google'), $request->user()->password)) {
            return back()->with('galat', 'Kata sandi tidak cocok. Akun Google tidak ditautkan.');
        }

        return $this->keGoogle($request, ['tujuan' => 'tautkan', 'pengguna' => $request->user()->id]);
    }

    /** Profil › Putuskan akun Google. Masuk dengan kata sandi tetap berlaku. */
    public function putuskan(Request $request)
    {
        $request->user()->forceFill([
            'google_sub' => null, 'google_email' => null, 'google_ditautkan_at' => null,
        ])->save();

        return redirect()->route('profil.edit')
            ->with('pesan', 'Akun Google diputuskan. Masuk berikutnya memakai alamat surel dan kata sandi.');
    }

    /** Google mengembalikan pengguna ke sini. */
    public function kembali(Request $request)
    {
        abort_unless(GoogleMasuk::aktif(), 404);

        $sesi = $request->session()->pull(self::SESI);
        $tujuan = $sesi['tujuan'] ?? 'masuk';

        if (! $sesi || ! hash_equals($sesi['state'], (string) $request->query('state'))) {
            return $this->gagal($tujuan, 'Permintaan kedaluwarsa atau tidak sah. Silakan ulangi.');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return $this->gagal($tujuan, 'Akses Google tidak diberikan. Tidak ada yang berubah.');
        }

        try {
            $identitas = $this->google->identitas((string) $request->query('code'));
        } catch (RuntimeException $e) {
            report($e);

            return $this->gagal($tujuan, 'Google tidak dapat dihubungi. Silakan coba lagi.');
        }

        return $tujuan === 'tautkan'
            ? $this->selesaiTautkan($request, $sesi, $identitas)
            : $this->selesaiMasuk($request, $identitas);
    }

    private function selesaiMasuk(Request $request, array $identitas)
    {
        if (Auth::check()) {
            return redirect()->route('usaha.pilih');
        }

        $pengguna = User::where('google_sub', $identitas['sub'])->first();

        if (! $pengguna) {
            return $this->gagal('masuk', 'Akun Google ini belum ditautkan ke akun RapiKas mana pun. '
                .'Masuk dengan surel dan kata sandi, lalu tautkan akun Google dari halaman Profil.');
        }

        if (! $pengguna->aktif) {
            return $this->gagal('masuk', 'Akun ini sedang dinonaktifkan. Hubungi pengelola usaha Anda.');
        }

        Auth::login($pengguna);
        $request->session()->regenerate();
        $pengguna->forceFill(['terakhir_masuk_at' => now()])->save();

        return redirect()->intended(route('usaha.pilih'));
    }

    private function selesaiTautkan(Request $request, array $sesi, array $identitas)
    {
        $pengguna = $request->user();

        // Sesi masuknya harus masih milik orang yang sama yang meminta tautan.
        if (! $pengguna || $pengguna->id !== ($sesi['pengguna'] ?? null)) {
            return $this->gagal('masuk', 'Sesi berubah sebelum akun Google selesai ditautkan. Silakan masuk dan ulangi.');
        }

        $dipakai = User::where('google_sub', $identitas['sub'])->where('id', '!=', $pengguna->id)->exists();
        if ($dipakai) {
            return $this->gagal('tautkan', 'Akun Google itu sudah ditautkan ke akun RapiKas lain. '
                .'Putuskan dulu dari akun tersebut, atau pilih akun Google yang berbeda.');
        }

        $pengguna->forceFill([
            'google_sub' => $identitas['sub'],
            'google_email' => $identitas['email'],
            'google_ditautkan_at' => now(),
        ])->save();

        return redirect()->route('profil.edit')
            ->with('pesan', 'Akun Google '.($identitas['email'] ?? '').' ditautkan. Sekarang Anda bisa masuk dengan Google.');
    }

    private function keGoogle(Request $request, array $isi)
    {
        $state = Str::random(40);
        $request->session()->put(self::SESI, $isi + ['state' => $state]);

        return redirect()->away($this->google->urlIzin($state));
    }

    private function gagal(string $tujuan, string $pesan)
    {
        return $tujuan === 'tautkan' && Auth::check()
            ? redirect()->route('profil.edit')->with('galat', $pesan)
            : redirect()->route('login')->with('galat', $pesan);
    }
}
