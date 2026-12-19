@extends('layouts.tamu')
@section('judul', 'Daftarkan Usaha')
@section('lebar', 'max-w-xl')

@section('isi')
    <h1 class="text-lg font-semibold">Daftarkan usaha Anda</h1>
    <p class="mt-1 mb-5 text-sm text-slate-500">
        Pembukuan Anda dibuatkan tersendiri dan tidak bercampur dengan usaha lain.
        Bagan akun dan tahun buku berjalan langsung disiapkan.
    </p>

    <form method="POST" action="{{ route('daftar') }}" class="space-y-4">
        @csrf

        <div>
            <label class="label" for="nama_usaha">Nama usaha</label>
            <input id="nama_usaha" name="nama_usaha" class="kolom" required maxlength="120"
                   placeholder="Warung Buah Segar" value="{{ old('nama_usaha') }}">
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="jenis_usaha">Jenis usaha</label>
                <select id="jenis_usaha" name="jenis_usaha" class="kolom" required>
                    @foreach (\App\Models\Usaha::JENIS as $kunci => $label)
                        <option value="{{ $kunci }}" @selected(old('jenis_usaha', 'dagang') === $kunci)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">Usaha jasa tidak perlu mencatat stok barang.</p>
            </div>

            <div>
                <label class="label" for="bentuk_badan">Bentuk usaha</label>
                <select id="bentuk_badan" name="bentuk_badan" class="kolom" required>
                    @foreach (\App\Models\Usaha::BENTUK_BADAN as $kunci => $label)
                        <option value="{{ $kunci }}" @selected(old('bentuk_badan', 'orang_pribadi') === $kunci)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">
                    Menentukan hak atas pembebasan PPh Final Rp500 juta setahun.
                </p>
            </div>
        </div>

        <hr class="border-slate-100">

        <div>
            <label class="label" for="nama">Nama pemilik</label>
            <input id="nama" name="nama" class="kolom" required maxlength="120" value="{{ old('nama') }}">
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="email">Alamat surel</label>
                <input id="email" name="email" type="email" class="kolom" required autocomplete="username"
                       value="{{ old('email') }}">
            </div>
            <div>
                <label class="label" for="telepon">Nomor HP <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                <input id="telepon" name="telepon" class="kolom" maxlength="25" value="{{ old('telepon') }}">
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="password">Kata sandi</label>
                <input id="password" name="password" type="password" class="kolom" required
                       autocomplete="new-password">
                <p class="mt-1 text-xs text-slate-500">Sekurang-kurangnya 8 huruf.</p>
            </div>
            <div>
                <label class="label" for="password_confirmation">Ulangi kata sandi</label>
                <input id="password_confirmation" name="password_confirmation" type="password" class="kolom" required
                       autocomplete="new-password">
            </div>
        </div>

        <label class="flex items-start gap-2 text-sm text-slate-600">
            <input type="checkbox" name="setuju" value="1" required class="mt-0.5" @checked(old('setuju'))>
            <span>
                Saya menyetujui <a href="{{ route('ketentuan') }}" target="_blank" class="font-medium text-rapi-700 hover:underline">Ketentuan Layanan</a>
                dan <a href="{{ route('privasi') }}" target="_blank" class="font-medium text-rapi-700 hover:underline">Kebijakan Privasi</a>,
                @if (config('rapikas.layanan_resmi'))
                    termasuk penyimpanan data di server Uni Eropa.
                @endif
            </span>
        </label>

        <button class="tombol-utama w-full">Daftarkan dan mulai</button>
    </form>

    <p class="mt-5 border-t border-slate-100 pt-4 text-center text-sm text-slate-600">
        Sudah punya akun?
        <a href="{{ route('login') }}" class="font-medium text-rapi-700 hover:underline">Masuk di sini</a>
    </p>
@endsection
