<?php

namespace App\Http\Controllers;

use App\Models\LogPusat;
use App\Models\User;
use App\Services\Exceptions\GalatPembukuan;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/**
 * Siapa saja yang boleh membuka pembukuan usaha ini, dan sebagai apa.
 *
 * Semuanya berlangsung di basis data pusat: akun pengguna dan keanggotaannya
 * memang tinggal di sana, supaya satu orang bisa memegang beberapa usaha
 * dengan satu kata sandi.
 */
class PenggunaController extends Controller
{
    public function __construct(private PengelolaUsaha $pengelola) {}

    public function index()
    {
        $usaha = $this->pengelola->wajib();

        return view('pengguna.index', [
            'usaha' => $usaha,
            'daftar' => $usaha->pengguna()->orderBy('nama')->get(),
            'peran' => config('rapikas.peran'),
        ]);
    }

    /**
     * Menambahkan orang ke usaha ini.
     *
     * Kalau surelnya sudah punya akun, akun itu yang ditautkan — tidak dibuatkan
     * yang baru. Membuat akun kedua dengan surel yang sama akan memaksa orang
     * itu mengingat kata sandi mana untuk usaha mana.
     */
    public function undang(Request $request)
    {
        $usaha = $this->pengelola->wajib();

        $data = $request->validate([
            'email' => ['required', 'email', 'max:180'],
            'nama' => ['nullable', 'string', 'max:120'],
            'peran' => ['required', 'in:'.implode(',', array_keys(config('rapikas.peran')))],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ], [], ['email' => 'alamat surel', 'peran' => 'peran', 'password' => 'kata sandi']);

        $pengguna = User::where('email', $data['email'])->first();

        if (! $pengguna) {
            if (blank($data['nama']) || blank($data['password'])) {
                return back()->withInput()->with('galat',
                    'Belum ada akun dengan surel itu. Isikan nama dan kata sandi awalnya untuk membuatkan akun baru.');
            }

            $pengguna = User::create([
                'nama' => $data['nama'],
                'email' => $data['email'],
                'password' => $data['password'],
            ])->sahkan();
        }

        if ($usaha->pengguna()->where('users.id', $pengguna->id)->exists()) {
            return back()->with('galat', "{$pengguna->nama} sudah terdaftar di usaha ini.");
        }

        DB::connection('pusat')->transaction(function () use ($usaha, $pengguna, $data, $request) {
            $usaha->pengguna()->attach($pengguna->id, ['peran' => $data['peran'], 'aktif' => true]);

            LogPusat::create([
                'usaha_id' => $usaha->id,
                'user_id' => Auth::id(),
                'aksi' => 'pengguna_ditambahkan',
                'keterangan' => "{$pengguna->nama} ditambahkan sebagai {$data['peran']}",
                'ip' => $request->ip(),
            ]);
        });

        return back()->with('pesan', "{$pengguna->nama} ditambahkan sebagai {$data['peran']}.");
    }

    public function perbarui(Request $request, User $user)
    {
        $usaha = $this->pengelola->wajib();

        $data = $request->validate([
            'peran' => ['required', 'in:'.implode(',', array_keys(config('rapikas.peran')))],
            'aktif' => ['nullable', 'boolean'],
        ], [], ['peran' => 'peran']);

        $this->pastikanBukanPemilikTerakhir($usaha, $user, $data['peran'], $request->boolean('aktif', true));

        $usaha->pengguna()->updateExistingPivot($user->id, [
            'peran' => $data['peran'],
            'aktif' => $request->boolean('aktif', true),
        ]);

        return back()->with('pesan', "Akses {$user->nama} diperbarui.");
    }

    public function cabut(Request $request, User $user)
    {
        $usaha = $this->pengelola->wajib();

        if ($user->id === Auth::id()) {
            throw new GalatPembukuan('Anda tidak dapat mencabut akses diri sendiri dari usaha ini.');
        }

        $this->pastikanBukanPemilikTerakhir($usaha, $user, null, false);

        $usaha->pengguna()->detach($user->id);

        LogPusat::create([
            'usaha_id' => $usaha->id,
            'user_id' => Auth::id(),
            'aksi' => 'pengguna_dicabut',
            'keterangan' => "Akses {$user->nama} dicabut",
            'ip' => $request->ip(),
        ]);

        return back()->with('pesan', "Akses {$user->nama} dicabut. Akunnya sendiri tidak dihapus.");
    }

    /**
     * Usaha harus selalu punya sekurang-kurangnya satu pemilik yang aktif.
     *
     * Tanpa pemeriksaan ini, admin bisa menurunkan pemilik terakhir menjadi
     * pelihat dan mengunci semua orang keluar dari pengaturannya sendiri.
     */
    private function pastikanBukanPemilikTerakhir($usaha, User $user, ?string $peranBaru, bool $aktifBaru): void
    {
        $sekarang = $usaha->pengguna()->where('users.id', $user->id)->first()?->pivot;

        if (! $sekarang || $sekarang->peran !== 'pemilik' || ! $sekarang->aktif) {
            return;
        }

        if ($peranBaru === 'pemilik' && $aktifBaru) {
            return;
        }

        $pemilikLain = $usaha->pengguna()
            ->wherePivot('peran', 'pemilik')
            ->wherePivot('aktif', true)
            ->where('users.id', '!=', $user->id)
            ->count();

        if ($pemilikLain === 0) {
            throw new GalatPembukuan(
                'Usaha harus punya sekurang-kurangnya satu pemilik yang aktif. '
                .'Angkat orang lain menjadi pemilik lebih dahulu.'
            );
        }
    }
}
