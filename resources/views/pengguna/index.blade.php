@extends('layouts.app')
@section('judul', 'Pengguna')
@section('subjudul', 'Siapa yang boleh membuka pembukuan '.$usaha->nama)

@section('isi')

    <div class="grid gap-4 lg:grid-cols-3">

        <div class="kartu overflow-hidden lg:col-span-2">
            <div class="border-b border-slate-100 px-4 py-3 font-medium">Daftar pengguna</div>

            <div class="overflow-x-auto">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Surel</th>
                            <th class="w-40">Peran</th>
                            <th>Terakhir membuka</th>
                            <th class="tanpa-cetak text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($daftar as $u)
                            <tr class="{{ $u->pivot->aktif ? '' : 'opacity-50' }}">
                                <td>
                                    <span class="font-medium">{{ $u->nama }}</span>
                                    @if ($u->id === auth()->id())
                                        <span class="lencana ml-1 bg-rapi-100 text-rapi-800">Anda</span>
                                    @endif
                                    @unless ($u->pivot->aktif)
                                        <span class="lencana ml-1 bg-slate-200 text-slate-600">nonaktif</span>
                                    @endunless
                                </td>
                                <td class="text-slate-600">{{ $u->email }}</td>
                                <td>
                                    <form method="POST" action="{{ route('pengguna.perbarui', $u) }}" class="flex items-center gap-2">
                                        @csrf @method('PUT')
                                        <select name="peran" class="kolom py-1 text-xs">
                                            @foreach ($peran as $kunci => $label)
                                                <option value="{{ $kunci }}" @selected($u->pivot->peran === $kunci)>
                                                    {{ ucfirst($kunci) }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <input type="hidden" name="aktif" value="1">
                                        <button class="text-xs text-rapi-700 hover:underline">Simpan</button>
                                    </form>
                                </td>
                                <td class="text-slate-500">
                                    {{ $u->pivot->terakhir_dibuka_at ? tanggal($u->pivot->terakhir_dibuka_at, true) : '—' }}
                                </td>
                                <td class="tanpa-cetak text-right">
                                    @if ($u->id !== auth()->id())
                                        <form method="POST" action="{{ route('pengguna.cabut', $u) }}" class="inline"
                                              onsubmit="return confirm('Cabut akses {{ $u->nama }} dari usaha ini? Akunnya sendiri tidak dihapus.')">
                                            @csrf @method('DELETE')
                                            <button class="text-xs text-red-700 hover:underline">Cabut akses</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">
                <p class="mb-1 font-medium text-slate-700">Arti tiap peran</p>
                <ul class="space-y-0.5">
                    @foreach ($peran as $label)
                        <li>{{ $label }}</li>
                    @endforeach
                </ul>
            </div>
        </div>

        {{-- ------------------------------------------------- Menambah orang --}}
        <form method="POST" action="{{ route('pengguna.undang') }}" class="kartu space-y-3 self-start p-4">
            @csrf
            <h2 class="font-medium">Tambah pengguna</h2>
            <p class="text-xs text-slate-500">
                Bila surelnya sudah punya akun RapiKas, akun itu yang ditautkan — ia akan memakai kata sandi yang
                sudah ada. Nama dan kata sandi hanya perlu diisi untuk orang yang benar-benar baru.
            </p>

            <div>
                <label class="label" for="email">Alamat surel</label>
                <input id="email" type="email" name="email" class="kolom" required maxlength="180" value="{{ old('email') }}">
            </div>

            <div>
                <label class="label" for="peran">Peran</label>
                <select id="peran" name="peran" class="kolom" required>
                    @foreach ($peran as $kunci => $label)
                        <option value="{{ $kunci }}" @selected(old('peran', 'kasir') === $kunci)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <details class="text-sm" @if ($errors->any()) open @endif>
                <summary class="cursor-pointer text-slate-600">Orang ini belum punya akun</summary>
                <div class="mt-3 space-y-3">
                    <div>
                        <label class="label" for="nama">Nama lengkap</label>
                        <input id="nama" name="nama" class="kolom" maxlength="120" value="{{ old('nama') }}">
                    </div>
                    <div>
                        <label class="label" for="password">Kata sandi awal</label>
                        <input id="password" type="password" name="password" class="kolom" autocomplete="new-password">
                    </div>
                    <div>
                        <label class="label" for="password_confirmation">Ulangi kata sandi</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="kolom"
                               autocomplete="new-password">
                    </div>
                </div>
            </details>

            <button class="tombol-utama w-full">Tambahkan</button>
        </form>
    </div>

@endsection
