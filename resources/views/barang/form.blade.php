@extends('layouts.app')
@section('judul', $barang ? 'Ubah '.$barang->nama : 'Tambah barang atau jasa')

@section('isi')

    <form method="POST" action="{{ $barang ? route('barang.update', $barang) : route('barang.store') }}"
          enctype="multipart/form-data"
          x-data="{ jenis: @js(old('jenis', $barang?->jenis ?? 'barang')) }"
          class="mx-auto max-w-3xl space-y-4">
        @csrf
        @if ($barang) @method('PUT') @endif

        <x-foto-nota :judul="$barang ? 'Tambah foto barang' : 'Isi dari foto label'"
                     keterangan="Foto label harga, kemasan, atau daftar harga. Nama, harga jual, barcode, dan satuannya dicoba dibaca otomatis — yang sudah terisi tidak ditimpa. Fotonya ikut tersimpan di halaman barang."
                     :opsi="['mode' => 'barang']" />

        <div class="kartu space-y-4 p-5">
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="kode">Kode</label>
                    <input id="kode" name="kode" class="kolom" required maxlength="30"
                           value="{{ old('kode', $barang?->kode) }}" placeholder="BH-001">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="nama">Nama</label>
                    <input id="nama" name="nama" class="kolom" required maxlength="150" value="{{ old('nama', $barang?->nama) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-4">
                <div>
                    <label class="label" for="jenis">Jenis</label>
                    <select id="jenis" name="jenis" class="kolom" x-model="jenis"
                            @if ($barang && $barang->kartuStok()->exists()) disabled @endif>
                        <option value="barang">Barang berstok</option>
                        <option value="jasa">Jasa</option>
                    </select>
                    @if ($barang && $barang->kartuStok()->exists())
                        {{-- Jenis dikunci setelah ada mutasi: mengubah barang berstok
                             menjadi jasa akan meninggalkan kartu stok tanpa pemiliknya,
                             dan nilai persediaan di neraca kehilangan dasarnya. --}}
                        <input type="hidden" name="jenis" value="{{ $barang->jenis }}">
                        <p class="mt-1 text-xs text-slate-500">Terkunci karena sudah ada mutasi stok.</p>
                    @endif
                </div>
                <div>
                    <label class="label" for="satuan">Satuan</label>
                    <input id="satuan" name="satuan" class="kolom" required maxlength="20"
                           value="{{ old('satuan', $barang?->satuan ?? 'pcs') }}" placeholder="kg, pcs, lusin">
                </div>
                <div>
                    <label class="label" for="kategori_id">Kategori</label>
                    <select id="kategori_id" name="kategori_id" class="kolom">
                        <option value="">—</option>
                        @foreach ($kategori as $k)
                            <option value="{{ $k->id }}" @selected(old('kategori_id', $barang?->kategori_id) == $k->id)>{{ $k->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="barcode">Barcode</label>
                    <input id="barcode" name="barcode" class="kolom" maxlength="40" value="{{ old('barcode', $barang?->barcode) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="harga_jual">Harga jual (Rp)</label>
                    <input id="harga_jual" type="number" step="0.01" min="0" name="harga_jual" class="kolom angka"
                           value="{{ old('harga_jual', $barang?->harga_jual ?? 0) }}">
                </div>
                <div x-show="jenis === 'barang'">
                    <label class="label" for="stok_minimum">Batas stok minimum</label>
                    <input id="stok_minimum" type="number" step="0.0001" min="0" name="stok_minimum" class="kolom angka"
                           value="{{ old('stok_minimum', $barang?->stok_minimum ?? 0) }}">
                    <p class="mt-1 text-xs text-slate-500">Muncul sebagai peringatan di dasbor bila stok turun sampai angka ini.</p>
                </div>
            </div>

            @if ($barang && $barang->dicatatStoknya())
                <div class="rounded-lg bg-slate-50 p-3 text-sm">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <div class="text-xs uppercase tracking-wide text-slate-500">Stok sekarang</div>
                            <div class="angka font-medium">{{ qty($barang->stok) }} {{ $barang->satuan }}</div>
                        </div>
                        <div>
                            <div class="text-xs uppercase tracking-wide text-slate-500">Harga pokok rata-rata</div>
                            <div class="angka font-medium">Rp {{ rupiah($barang->hpp_rata2) }}</div>
                        </div>
                        <div>
                            <div class="text-xs uppercase tracking-wide text-slate-500">Nilai persediaan</div>
                            <div class="angka font-medium">Rp {{ rupiah($barang->nilai_persediaan) }}</div>
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">
                        Stok dan harga pokok tidak diubah dari sini — keduanya bergerak sendiri mengikuti pembelian
                        dan penjualan. Untuk mencocokkan dengan hitung fisik, pakailah tombol Sesuaikan Stok.
                    </p>
                </div>
            @endif
        </div>

        {{-- ------------------------------------------------------ Akun bawaan --}}
        <details class="kartu p-5" @if ($errors->has('akun_persediaan_id') || $errors->has('akun_penjualan_id')) open @endif>
            <summary class="cursor-pointer font-medium">Akun khusus untuk barang ini</summary>
            <p class="mt-1 text-sm text-slate-500">
                Kosongkan saja bila tidak yakin — akun bawaan dari Pengaturan yang akan dipakai. Isi hanya bila barang
                ini perlu dibukukan ke akun yang berbeda, misalnya lini dagang yang dipisah pelaporannya.
            </p>

            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div x-show="jenis === 'barang'">
                    <label class="label" for="akun_persediaan_id">Akun persediaan</label>
                    <select id="akun_persediaan_id" name="akun_persediaan_id" class="kolom">
                        <option value="">— bawaan —</option>
                        @foreach ($akunPersediaan as $a)
                            <option value="{{ $a->id }}" @selected(old('akun_persediaan_id', $barang?->akun_persediaan_id) == $a->id)>
                                {{ $a->kode }} — {{ $a->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="akun_penjualan_id">Akun pendapatan</label>
                    <select id="akun_penjualan_id" name="akun_penjualan_id" class="kolom">
                        <option value="">— bawaan —</option>
                        @foreach ($akunPenjualan as $a)
                            <option value="{{ $a->id }}" @selected(old('akun_penjualan_id', $barang?->akun_penjualan_id) == $a->id)>
                                {{ $a->kode }} — {{ $a->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div x-show="jenis === 'barang'">
                    <label class="label" for="akun_hpp_id">Akun harga pokok</label>
                    <select id="akun_hpp_id" name="akun_hpp_id" class="kolom">
                        <option value="">— bawaan —</option>
                        @foreach ($akunHpp as $a)
                            <option value="{{ $a->id }}" @selected(old('akun_hpp_id', $barang?->akun_hpp_id) == $a->id)>
                                {{ $a->kode }} — {{ $a->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </details>

        <div class="kartu space-y-3 p-5">
            <div>
                <label class="label" for="catatan">Catatan</label>
                <textarea id="catatan" name="catatan" class="kolom" rows="2" maxlength="500">{{ old('catatan', $barang?->catatan) }}</textarea>
            </div>

            @if ($usahaAktif->memungutPpn())
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="kena_ppn" value="1" @checked(old('kena_ppn', $barang?->kena_ppn ?? true))
                           class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                    Dikenai PPN
                </label>
            @endif

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $barang?->aktif ?? true))
                       class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                Aktif — muncul di pilihan saat membuat faktur
            </label>
        </div>

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan</button>
            <a href="{{ route('barang.index') }}" class="tombol-biasa">Batal</a>
        </div>
    </form>

@endsection
