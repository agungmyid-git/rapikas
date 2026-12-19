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

    @if (\App\Services\GoogleMasuk::aktif())
        {{-- Di luar formulir profil: formulir tidak boleh bersarang. --}}
        <div class="kartu mx-auto mt-4 max-w-xl space-y-3 p-5">
            <h2 class="flex items-center gap-2 font-medium"><svg viewBox="0 0 48 48" class="h-4 w-4" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg> Masuk dengan Google</h2>

            @if ($pengguna->google_sub)
                <p class="text-sm text-slate-600">
                    Tertaut ke <strong>{{ $pengguna->google_email ?? 'akun Google' }}</strong>
                    sejak {{ $pengguna->google_ditautkan_at?->translatedFormat('d F Y') }}.
                    Anda bisa masuk dengan akun Google ini atau tetap dengan surel dan kata sandi.
                </p>
                <form method="POST" action="{{ route('profil.google.putuskan') }}"
                      onsubmit="return confirm('Putuskan akun Google? Masuk berikutnya memakai surel dan kata sandi.')">
                    @csrf @method('DELETE')
                    <button class="tombol-biasa">Putuskan</button>
                </form>
                <p class="text-xs text-slate-500">Mau ganti ke akun Google lain? Putuskan dulu, lalu tautkan yang baru.</p>
            @else
                <p class="text-sm text-slate-600">
                    Tautkan akun Google supaya bisa masuk cukup dengan satu klik. Masuk dengan surel dan kata sandi
                    tetap berlaku. RapiKas hanya membaca alamat surel akun Google Anda, bukan isi Gmail atau Drive.
                </p>
                <form method="POST" action="{{ route('profil.google.tautkan') }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <label class="label" for="sandi_google">Kata sandi sekarang</label>
                        <input id="sandi_google" type="password" name="sandi_google" class="kolom" required
                               autocomplete="current-password">
                    </div>
                    <button class="tombol-utama">Tautkan akun Google</button>
                </form>
            @endif
        </div>
    @endif

    @foreach ($pengguna->usahaTersedia()->get() as $u)
        @if (session('usaha_id') != $u->id)
            <form id="buka-usaha-{{ $u->id }}" method="POST" action="{{ route('usaha.buka', $u) }}" class="hidden">
                @csrf
            </form>
        @endif
    @endforeach

@endsection
