@extends('layouts.tamu')
@section('judul', 'Masuk')

@section('isi')
    <h1 class="mb-5 text-lg font-semibold">Masuk ke pembukuan Anda</h1>

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf

        <div>
            <label class="label" for="email">Alamat surel</label>
            <input id="email" name="email" type="email" class="kolom" required autofocus
                   autocomplete="username" value="{{ old('email') }}">
        </div>

        <div>
            <label class="label" for="password">Kata sandi</label>
            <input id="password" name="password" type="password" class="kolom" required
                   autocomplete="current-password">
        </div>

        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" name="ingat" value="1" class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
            Ingat saya di perangkat ini
        </label>

        <button class="tombol-utama w-full">Masuk</button>
    </form>

    @if (config('rapikas.pendaftaran_terbuka'))
        <p class="mt-5 border-t border-slate-100 pt-4 text-center text-sm text-slate-600">
            Belum punya pembukuan?
            <a href="{{ route('daftar') }}" class="font-medium text-rapi-700 hover:underline">Daftarkan usaha Anda</a>
        </p>
    @endif
@endsection

