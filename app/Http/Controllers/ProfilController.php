<?php

namespace App\Http\Controllers;

use App\Support\GambarUnggahan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Profil akun pengguna. Tinggal di basis data pusat, bukan di pembukuan usaha. */
class ProfilController extends Controller
{
    public function edit()
    {
        return view('profil', ['pengguna' => Auth::user()]);
    }

    public function perbarui(Request $request)
    {
        $pengguna = Auth::user();

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', Rule::unique('pusat.users', 'email')->ignore($pengguna->id)],
            'telepon' => ['nullable', 'string', 'max:25'],
            // 'image' menolak apa pun yang tidak dapat dibaca sebagai gambar,
            // 'mimes' memeriksa isi berkasnya dan bukan namanya. Keduanya
            // dipakai bersama: berkas berbahaya yang diberi nama .jpg tidak
            // cukup ditolak oleh salah satunya saja.
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'hapus_foto' => ['nullable', 'boolean'],
            'sandi_lama' => ['nullable', 'required_with:password', 'string'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ], [
            'sandi_lama.required_with' => 'Masukkan kata sandi lama untuk menggantinya.',
        ], [
            'nama' => 'nama', 'email' => 'alamat surel', 'password' => 'kata sandi baru',
            'foto' => 'foto profil',
        ]);

        // Kata sandi lama diminta walau penggunanya sudah masuk: perangkat yang
        // ditinggalkan terbuka adalah cara paling lazim akun diambil alih.
        if (! empty($data['password'])) {
            if (! Hash::check($data['sandi_lama'], $pengguna->password)) {
                return back()->withInput()->with('galat', 'Kata sandi lama tidak cocok.');
            }

            $pengguna->password = $data['password'];
        }

        if ($request->boolean('hapus_foto')) {
            GambarUnggahan::buang($pengguna->foto);
            $pengguna->foto = null;
        } elseif ($request->hasFile('foto')) {
            $pengguna->foto = GambarUnggahan::ganti($request->file('foto'), $pengguna->foto, 'foto-profil');
        }

        $pengguna->fill($request->only('nama', 'email', 'telepon'))->save();

        return back()->with('pesan', 'Profil diperbarui.');
    }
}
