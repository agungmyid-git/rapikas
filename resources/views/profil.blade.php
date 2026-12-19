@extends('layouts.app')
@section('judul', 'Profil Saya')
@section('subjudul', 'Akun ini berlaku untuk semua usaha yang Anda pegang')

@section('isi')

    <form method="POST" action="{{ route('profil.perbarui') }}" enctype="multipart/form-data"
          class="mx-auto max-w-xl space-y-4">
        @csrf @method('PUT')

        <div class="kartu space-y-4 p-5">
            <h2 class="font-medium">Foto profil</h2>

            <div class="flex items-center gap-4" x-data="{ hapus: false }">
                <x-avatar :pengguna="$pengguna" ukuran="h-16 w-16" teks="text-lg"
                          x-show="!hapus" />
                <span x-show="hapus" x-cloak
                      class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full border border-dashed border-slate-300 text-lg font-semibold text-slate-400">
                    {{ $pengguna->inisial() }}
                </span>

                <div class="min-w-0 flex-1 space-y-2">
                    <input type="file" name="foto" accept="image/jpeg,image/png,image/webp"
                           x-bind:disabled="hapus"
                           class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-rapi-50 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-rapi-700 hover:file:bg-rapi-100 disabled:opacity-40">
                    <p class="text-xs text-slate-500">JPG, PNG, atau WebP. Paling besar 2 MB.</p>

                    @if ($pengguna->fotoUrl())
                        <label class="flex items-center gap-2 text-sm text-slate-600">
                            <input type="checkbox" name="hapus_foto" value="1" x-model="hapus"
                                   class="rounded border-slate-300">
                            Hapus foto, kembali memakai inisial
                        </label>
                    @endif
                </div>
            </div>
        </div>

        <div class="kartu space-y-4 p-5">
            <h2 class="font-medium">Data diri</h2>

            <div>
                <label class="label" for="nama">Nama lengkap</label>
                <input id="nama" name="nama" class="kolom" required maxlength="120" value="{{ old('nama', $pengguna->nama) }}">
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="email">Alamat surel</label>
                    <input id="email" type="email" name="email" class="kolom" required maxlength="180"
                           value="{{ old('email', $pengguna->email) }}">
                    <p class="mt-1 text-xs text-slate-500">Dipakai untuk masuk ke seluruh usaha Anda.</p>
                </div>
                <div>
                    <label class="label" for="telepon">Nomor HP</label>
                    <input id="telepon" name="telepon" class="kolom" maxlength="25" value="{{ old('telepon', $pengguna->telepon) }}">
                </div>
            </div>
        </div>

        <div class="kartu space-y-4 p-5">
            <h2 class="font-medium">Ganti kata sandi</h2>
            <p class="text-sm text-slate-500">
                Kosongkan bila tidak ingin menggantinya. Kata sandi lama tetap diminta walau Anda sudah masuk —
                perangkat yang ditinggalkan terbuka adalah cara paling lazim akun diambil alih orang lain.
            </p>

            <div>
                <label class="label" for="sandi_lama">Kata sandi sekarang</label>
                <input id="sandi_lama" type="password" name="sandi_lama" class="kolom" autocomplete="current-password">
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="password">Kata sandi baru</label>
                    <input id="password" type="password" name="password" class="kolom" autocomplete="new-password">
                </div>
                <div>
                    <label class="label" for="password_confirmation">Ulangi kata sandi baru</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" class="kolom"
                           autocomplete="new-password">
                </div>
            </div>
        </div>

        <div class="kartu p-5">
            <h2 class="font-medium">Usaha yang Anda pegang</h2>
            <div class="mt-3 space-y-2">
                @foreach ($pengguna->usahaTersedia()->get() as $u)
                    <div class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <span>
                            <span class="font-medium">{{ $u->nama }}</span>
                            <span class="block text-xs text-slate-500">peran: {{ $u->pivot->peran }}</span>
                        </span>
                        @if (session('usaha_id') == $u->id)
                            <span class="lencana bg-rapi-100 text-rapi-800">sedang dibuka</span>
                        @else
                            {{-- Tombolnya menunjuk formulir di luar lewat atribut form.
                                 Formulir tidak boleh bersarang: browser membuang tag yang
                                 di dalam, sehingga tombol ini akan menjadi milik formulir
                                 profil dan menekannya menyimpan profil alih-alih membuka
                                 usaha. --}}
                            <button type="submit" form="buka-usaha-{{ $u->id }}"
                                    class="text-xs text-rapi-700 hover:underline">Buka</button>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan</button>
            <a href="{{ route('dasbor') }}" class="tombol-biasa">Kembali</a>
        </div>
    </form>

    @foreach ($pengguna->usahaTersedia()->get() as $u)
        @if (session('usaha_id') != $u->id)
            <form id="buka-usaha-{{ $u->id }}" method="POST" action="{{ route('usaha.buka', $u) }}" class="hidden">
                @csrf
            </form>
        @endif
    @endforeach

@endsection
