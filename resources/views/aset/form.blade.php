@extends('layouts.app')
@section('judul', 'Tambah aset tetap')
@section('subjudul', 'Barang yang dipakai bertahun-tahun, bukan yang habis sekali pakai')

@section('isi')

    <form method="POST" action="{{ route('aset.simpan') }}" enctype="multipart/form-data"
          x-data="{ harga: 0, residu: 0, umur: 48 }"
          class="mx-auto max-w-2xl space-y-4">
        @csrf

        <x-foto-nota keterangan="Foto nota atau faktur pembelian asetnya. Tanggal, harga, nama barang, dan nomor notanya dicoba dibaca otomatis; fotonya ikut tersimpan sebagai bukti perolehan."
                     :opsi="['mode' => 'aset']" />

        <div class="kartu space-y-4 p-5">
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="kode">Kode <span class="font-normal text-slate-400">(otomatis bila kosong)</span></label>
                    <input id="kode" name="kode" class="kolom" maxlength="30" value="{{ old('kode') }}">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="nama">Nama aset</label>
                    <input id="nama" name="nama" class="kolom" required maxlength="150"
                           value="{{ old('nama') }}" placeholder="Kulkas pendingin buah 2 pintu">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="kategori">Kategori</label>
                    <input id="kategori" name="kategori" class="kolom" maxlength="40" value="{{ old('kategori') }}"
                           placeholder="Peralatan / Kendaraan / Bangunan">
                </div>
                <div>
                    <label class="label" for="tanggal_perolehan">Tanggal perolehan</label>
                    <input id="tanggal_perolehan" type="date" name="tanggal_perolehan" class="kolom" required
                           value="{{ old('tanggal_perolehan', now()->toDateString()) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="harga_perolehan">Harga perolehan (Rp)</label>
                    <input id="harga_perolehan" type="number" step="0.01" min="1" name="harga_perolehan"
                           class="kolom angka" required x-model.number="harga" value="{{ old('harga_perolehan') }}">
                </div>
                <div>
                    <label class="label" for="nilai_residu">Nilai sisa (Rp)</label>
                    <input id="nilai_residu" type="number" step="0.01" min="0" name="nilai_residu"
                           class="kolom angka" x-model.number="residu" value="{{ old('nilai_residu', 0) }}">
                    <p class="mt-1 text-xs text-slate-500">Perkiraan nilai di akhir umur pakai. Umumnya nol.</p>
                </div>
                <div>
                    <label class="label" for="umur_bulan">Umur manfaat (bulan)</label>
                    <input id="umur_bulan" type="number" min="1" max="600" name="umur_bulan" class="kolom angka" required
                           x-model.number="umur" value="{{ old('umur_bulan', 48) }}">
                    <p class="mt-1 text-xs text-slate-500">48 bulan = 4 tahun.</p>
                </div>
            </div>

            <div class="rounded-lg bg-slate-50 p-3 text-sm">
                <span class="text-slate-600">Penyusutan garis lurus:</span>
                <span class="angka font-semibold"
                      x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(
                          umur > 0 ? Math.round((harga - residu) / umur) : 0)"></span>
                <span class="text-slate-600">per bulan</span>
                <p class="mt-1 text-xs text-slate-500">
                    Penyusutan dimulai bulan sesudah perolehan, dan dihitung saat Anda menekan tombol
                    "Hitung penyusutan" di daftar aset — bukan otomatis tiap malam.
                </p>
            </div>
        </div>

        <div class="kartu space-y-4 p-5">
            <h2 class="font-medium">Akun yang dipakai</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="akun_aset_id">Akun aset</label>
                    <select id="akun_aset_id" name="akun_aset_id" class="kolom" required>
                        @foreach ($akunAset as $a)
                            <option value="{{ $a->id }}" @selected(old('akun_aset_id') == $a->id)>{{ $a->kode }} — {{ $a->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="akun_akumulasi_id">Akun akumulasi penyusutan</label>
                    <select id="akun_akumulasi_id" name="akun_akumulasi_id" class="kolom" required>
                        @foreach ($akunAkumulasi as $a)
                            <option value="{{ $a->id }}" @selected(old('akun_akumulasi_id') == $a->id)>{{ $a->kode }} — {{ $a->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="akun_beban_id">Akun beban penyusutan</label>
                    <select id="akun_beban_id" name="akun_beban_id" class="kolom" required>
                        @foreach ($akunBeban as $a)
                            <option value="{{ $a->id }}"
                                @selected(old('akun_beban_id', $akunBeban->firstWhere('kode', '6-1105')?->id) == $a->id)>
                                {{ $a->kode }} — {{ $a->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="akun_lawan_id">Dibayar dari / diutangkan ke</label>
                    <select id="akun_lawan_id" name="akun_lawan_id" class="kolom" required>
                        @foreach ($akunLawan as $a)
                            <option value="{{ $a->id }}" @selected(old('akun_lawan_id') == $a->id)>{{ $a->kode }} — {{ $a->nama }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">
                        Pilih akun kas atau bank bila dibayar tunai, atau akun utang bila dicicil.
                    </p>
                </div>
            </div>

            <div>
                <label class="label" for="keterangan">Keterangan</label>
                <input id="keterangan" name="keterangan" class="kolom" maxlength="200" value="{{ old('keterangan') }}">
            </div>
        </div>

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan dan bukukan perolehan</button>
            <a href="{{ route('aset.index') }}" class="tombol-biasa">Batal</a>
        </div>
    </form>

@endsection
