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

@section('setelah-kartu')
    <div class="mt-5 flex justify-center">
        <a href="https://saweria.co/agungmyid" target="_blank" rel="noopener"
           class="inline-flex items-center gap-2 rounded-full bg-pink-600 px-5 py-2 text-sm font-semibold text-white
                  shadow-sm transition hover:bg-pink-700">
            <svg viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                <path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 01-.383-.218 25.18 25.18 0 01-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0112 5.052 5.5 5.5 0 0116.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 01-4.244 3.17 15.247 15.247 0 01-.383.219l-.022.012-.007.004-.003.001a.752.752 0 01-.704 0l-.003-.001z"/>
            </svg>
            Beri Dukungan
        </a>
    </div>
@endsection
