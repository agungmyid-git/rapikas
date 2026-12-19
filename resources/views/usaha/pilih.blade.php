@extends('layouts.tamu')
@section('judul', 'Pilih Usaha')
@section('lebar', 'max-w-lg')

@section('isi')
    <h1 class="text-lg font-semibold">Buka pembukuan yang mana?</h1>
    <p class="mt-1 mb-5 text-sm text-slate-500">
        Halo {{ auth()->user()->nama }}. Tiap usaha punya pembukuannya sendiri dan tidak saling melihat.
    </p>

    @forelse ($daftar as $usaha)
        <form method="POST" action="{{ route('usaha.buka', $usaha) }}" class="mb-2">
            @csrf
            <button class="flex w-full items-center gap-3 rounded-lg border border-slate-200 p-3 text-left transition
                           hover:border-rapi-400 hover:bg-rapi-50">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-rapi-700 text-sm font-semibold text-white">
                    {{ strtoupper(mb_substr($usaha->nama, 0, 2)) }}
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium">{{ $usaha->nama }}</span>
                    <span class="block text-xs text-slate-500">
                        {{ \App\Models\Usaha::JENIS[$usaha->jenis_usaha] ?? $usaha->jenis_usaha }}
                        &middot; peran Anda: {{ $usaha->pivot->peran }}
                    </span>
                </span>
                @if ($usaha->status !== 'aktif')
                    <x-status :nilai="$usaha->status" />
                @endif
            </button>
        </form>
    @empty
        <x-kosong pesan="Belum ada usaha yang bisa Anda buka."
                  petunjuk="Daftarkan usaha baru, atau minta pemiliknya menambahkan akun Anda." />
    @endforelse

    {{--
        Pembukuan yang ditutup. Hanya muncul bagi pemiliknya, dan hanya di sini:
        usaha nonaktif memang tidak bisa dibuka, sehingga tanpa daftar ini
        pemiliknya justru terkurung di luar pembukuannya sendiri.
    --}}
    @if ($nonaktif->isNotEmpty())
        <div class="mt-5 border-t border-slate-100 pt-4">
            <p class="text-xs font-medium text-slate-500">Pembukuan yang Anda tutup</p>
            <p class="mt-0.5 mb-2 text-xs text-slate-400">
                Datanya masih utuh. Buka kembali bila hendak dipakai lagi.
            </p>

            @foreach ($nonaktif as $usaha)
                <form method="POST" action="{{ route('usaha.aktifkan', $usaha) }}"
                      class="mb-2 flex items-center gap-3 rounded-lg border border-dashed border-slate-200 p-3">
                    @csrf
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-200 text-sm font-semibold text-slate-500">
                        {{ strtoupper(mb_substr($usaha->nama, 0, 2)) }}
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium text-slate-500">{{ $usaha->nama }}</span>
                        <span class="block text-xs text-slate-400">Ditutup</span>
                    </span>
                    <button class="tombol-biasa shrink-0 text-xs">Buka kembali</button>
                </form>
            @endforeach
        </div>
    @endif

    <a href="{{ route('usaha.baru') }}" class="tombol-biasa mt-4 w-full">
        <x-ikon nama="tambah" class="h-4 w-4" /> Tambah usaha baru
    </a>

    <form method="POST" action="{{ route('keluar') }}" class="mt-4 border-t border-slate-100 pt-4 text-center">
        @csrf
        <button class="text-sm text-slate-500 hover:text-red-700 hover:underline">Keluar dari akun ini</button>
    </form>
@endsection
