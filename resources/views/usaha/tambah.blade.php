@extends('layouts.tamu')
@section('judul', 'Tambah Usaha')
@section('lebar', 'max-w-lg')

@section('isi')
    <h1 class="text-lg font-semibold">Tambah usaha baru</h1>
    <p class="mt-1 mb-5 text-sm text-slate-500">
        Pembukuannya dibuat terpisah dari usaha Anda yang lain. Angka keduanya tidak akan pernah bercampur.
    </p>

    <form method="POST" action="{{ route('usaha.baru') }}" class="space-y-4">
        @csrf

        <div>
            <label class="label" for="nama_usaha">Nama usaha</label>
            <input id="nama_usaha" name="nama_usaha" class="kolom" required maxlength="120"
                   value="{{ old('nama_usaha') }}">
        </div>

        <div>
            <label class="label" for="jenis_usaha">Jenis usaha</label>
            <select id="jenis_usaha" name="jenis_usaha" class="kolom" required>
                @foreach (\App\Models\Usaha::JENIS as $kunci => $label)
                    <option value="{{ $kunci }}" @selected(old('jenis_usaha', 'dagang') === $kunci)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="label" for="bentuk_badan">Bentuk usaha</label>
            <select id="bentuk_badan" name="bentuk_badan" class="kolom" required>
                @foreach (\App\Models\Usaha::BENTUK_BADAN as $kunci => $label)
                    <option value="{{ $kunci }}" @selected(old('bentuk_badan', 'orang_pribadi') === $kunci)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <button class="tombol-utama w-full">Buat pembukuannya</button>
        <a href="{{ route('usaha.pilih') }}" class="tombol-biasa w-full">Kembali</a>
    </form>
@endsection
