@extends('layouts.app')
@section('judul', $akunKas ? 'Ubah '.$akunKas->nama : 'Tambah tempat uang')

@section('isi')

    <form method="POST" action="{{ $akunKas ? route('akun-kas.update', $akunKas) : route('akun-kas.store') }}"
          x-data="{ jenis: @js(old('jenis', $akunKas?->jenis ?? 'kas')) }"
          class="mx-auto max-w-xl space-y-4">
        @csrf
        @if ($akunKas) @method('PUT') @endif

        <div class="kartu space-y-4 p-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="nama">Nama</label>
                    <input id="nama" name="nama" class="kolom" required maxlength="100"
                           value="{{ old('nama', $akunKas?->nama) }}" placeholder="Kas Tunai / BRI Simpedes">
                </div>
                <div>
                    <label class="label" for="jenis">Jenis</label>
                    <select id="jenis" name="jenis" class="kolom" x-model="jenis" required>
                        @foreach (\App\Models\AkunKas::JENIS as $kunci => $label)
                            <option value="{{ $kunci }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div x-show="jenis !== 'kas'" class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="bank">Nama bank / penyedia</label>
                    <input id="bank" name="bank" class="kolom" maxlength="60" value="{{ old('bank', $akunKas?->bank) }}">
                </div>
                <div>
                    <label class="label" for="no_rekening">Nomor rekening</label>
                    <input id="no_rekening" name="no_rekening" class="kolom angka" maxlength="40"
                           value="{{ old('no_rekening', $akunKas?->no_rekening) }}">
                </div>
                <div>
                    <label class="label" for="atas_nama">Atas nama</label>
                    <input id="atas_nama" name="atas_nama" class="kolom" maxlength="150"
                           value="{{ old('atas_nama', $akunKas?->atas_nama) }}">
                </div>
            </div>

            <div>
                <label class="label" for="akun_id">Akun buku besar</label>
                <select id="akun_id" name="akun_id" class="kolom" required>
                    <option value="">— pilih akun —</option>
                    @foreach ($akun as $a)
                        <option value="{{ $a->id }}" @selected(old('akun_id', $akunKas?->akun_id) == $a->id)>
                            {{ $a->kode }} — {{ $a->nama }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">
                    Satu akun hanya boleh mewakili satu tempat uang. Kalau dua kas menunjuk akun yang sama,
                    mutasinya tercampur dan rekening koran tidak lagi bisa dicocokkan.
                </p>
            </div>

            <div class="space-y-2 rounded-lg bg-slate-50 p-3 text-sm">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="utama" value="1" @checked(old('utama', $akunKas?->utama ?? false))
                           class="mt-0.5 rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                    <span>
                        <span class="font-medium">Jadikan tempat uang utama</span>
                        <span class="block text-xs text-slate-500">Dipilih lebih dulu di setiap formulir. Hanya boleh satu.</span>
                    </span>
                </label>

                <label class="flex items-center gap-2">
                    <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $akunKas?->aktif ?? true))
                           class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                    Aktif
                </label>
            </div>
        </div>

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan</button>
            <a href="{{ route('akun-kas.index') }}" class="tombol-biasa">Batal</a>
        </div>
    </form>

@endsection
