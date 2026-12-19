@extends('layouts.app')
@section('judul', $kontak ? 'Ubah '.$kontak->nama : 'Tambah pelanggan atau pemasok')

@section('isi')

    <form method="POST" action="{{ $kontak ? route('kontak.update', $kontak) : route('kontak.store') }}"
          class="mx-auto max-w-2xl space-y-4">
        @csrf
        @if ($kontak) @method('PUT') @endif

        <div class="kartu space-y-4 p-5">
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label class="label" for="nama">Nama</label>
                    <input id="nama" name="nama" class="kolom" required maxlength="150"
                           value="{{ old('nama', $kontak?->nama) }}">
                </div>
                <div>
                    <label class="label" for="kode">Kode <span class="font-normal text-slate-400">(boleh kosong)</span></label>
                    <input id="kode" name="kode" class="kolom" maxlength="20" value="{{ old('kode', $kontak?->kode) }}"
                           placeholder="PLG-001">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="jenis">Jenis</label>
                    <select id="jenis" name="jenis" class="kolom" required>
                        @foreach (\App\Models\Kontak::JENIS as $kunci => $label)
                            <option value="{{ $kunci }}" @selected(old('jenis', $kontak?->jenis ?? 'pelanggan') === $kunci)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">
                        Pilih "Pelanggan dan Pemasok" bila Anda berjualan kepada sekaligus berbelanja dari orang yang sama.
                    </p>
                </div>
                <div>
                    <label class="label" for="nama_kontak">Nama orang yang dihubungi</label>
                    <input id="nama_kontak" name="nama_kontak" class="kolom" maxlength="150"
                           value="{{ old('nama_kontak', $kontak?->nama_kontak) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="telepon">Telepon / HP</label>
                    <input id="telepon" name="telepon" class="kolom" maxlength="25" value="{{ old('telepon', $kontak?->telepon) }}">
                </div>
                <div>
                    <label class="label" for="email">Surel</label>
                    <input id="email" type="email" name="email" class="kolom" maxlength="150" value="{{ old('email', $kontak?->email) }}">
                </div>
                <div>
                    <label class="label" for="npwp">NPWP</label>
                    <input id="npwp" name="npwp" class="kolom" maxlength="25" value="{{ old('npwp', $kontak?->npwp) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label class="label" for="alamat">Alamat</label>
                    <input id="alamat" name="alamat" class="kolom" maxlength="200" value="{{ old('alamat', $kontak?->alamat) }}">
                </div>
                <div>
                    <label class="label" for="kota">Kota</label>
                    <input id="kota" name="kota" class="kolom" maxlength="60" value="{{ old('kota', $kontak?->kota) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="batas_piutang">Batas piutang (Rp)</label>
                    <input id="batas_piutang" type="number" step="0.01" min="0" name="batas_piutang" class="kolom angka"
                           value="{{ old('batas_piutang', $kontak?->batas_piutang ?? 0) }}">
                    <p class="mt-1 text-xs text-slate-500">Nol berarti tanpa batas. Dipakai sebagai peringatan, bukan penghalang.</p>
                </div>
                <div>
                    <label class="label" for="tempo_hari">Tempo pembayaran (hari)</label>
                    <input id="tempo_hari" type="number" min="0" max="365" name="tempo_hari" class="kolom angka"
                           value="{{ old('tempo_hari', $kontak?->tempo_hari ?? 0) }}">
                </div>
            </div>

            <div>
                <label class="label" for="catatan">Catatan</label>
                <textarea id="catatan" name="catatan" class="kolom" rows="2" maxlength="500">{{ old('catatan', $kontak?->catatan) }}</textarea>
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $kontak?->aktif ?? true))
                       class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                Aktif — muncul di daftar pilihan saat membuat faktur
            </label>
        </div>

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan</button>
            <a href="{{ route('kontak.index') }}" class="tombol-biasa">Batal</a>
        </div>
    </form>

@endsection
