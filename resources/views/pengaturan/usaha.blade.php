@extends('layouts.app')
@section('judul', 'Profil Usaha')
@section('subjudul', 'Identitas yang tercetak di nota dan laporan')

@section('isi')

    <form method="POST" action="{{ route('pengaturan.usaha.simpan') }}" enctype="multipart/form-data"
          class="mx-auto max-w-3xl space-y-4">
        @csrf @method('PUT')

        <div class="kartu space-y-4 p-5">
            <h2 class="font-medium">Identitas</h2>

            <div class="flex items-center gap-4" x-data="{ hapus: false }">
                @php($logo = $usaha->logoUrl())

                <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-white">
                    @if ($logo)
                        {{-- object-contain, bukan cover: logo perusahaan harus tampil
                             utuh. Memotong pinggirnya supaya penuh justru merusak
                             lambang yang bentuknya sudah ditentukan pemiliknya. --}}
                        <img src="{{ $logo }}" alt="Logo {{ $usaha->nama }}"
                             class="h-full w-full object-contain p-1" x-show="!hapus">
                        <span x-show="hapus" x-cloak class="text-xs text-slate-400">tanpa logo</span>
                    @else
                        <span class="text-xs text-slate-400">tanpa logo</span>
                    @endif
                </div>

                <div class="min-w-0 flex-1 space-y-2">
                    <label class="label" for="logo">Logo usaha</label>
                    <input id="logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp"
                           x-bind:disabled="hapus"
                           class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-rapi-50 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-rapi-700 hover:file:bg-rapi-100 disabled:opacity-40">
                    <p class="text-xs text-slate-500">
                        JPG, PNG, atau WebP. Paling besar 2 MB. Ikut tercetak di kepala setiap laporan.
                    </p>

                    @if ($logo)
                        <label class="flex items-center gap-2 text-sm text-slate-600">
                            <input type="checkbox" name="hapus_logo" value="1" x-model="hapus"
                                   class="rounded border-slate-300">
                            Hapus logo
                        </label>
                    @endif
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="nama">Nama usaha</label>
                    <input id="nama" name="nama" class="kolom" required maxlength="120" value="{{ old('nama', $usaha->nama) }}">
                </div>
                <div>
                    <label class="label" for="nama_pemilik">Nama pemilik</label>
                    <input id="nama_pemilik" name="nama_pemilik" class="kolom" required maxlength="120"
                           value="{{ old('nama_pemilik', $usaha->nama_pemilik) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="jenis_usaha">Jenis usaha</label>
                    <select id="jenis_usaha" name="jenis_usaha" class="kolom">
                        @foreach (\App\Models\Usaha::JENIS as $kunci => $label)
                            <option value="{{ $kunci }}" @selected(old('jenis_usaha', $usaha->jenis_usaha) === $kunci)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="bentuk_badan">Bentuk badan usaha</label>
                    <select id="bentuk_badan" name="bentuk_badan" class="kolom">
                        @foreach (\App\Models\Usaha::BENTUK_BADAN as $kunci => $label)
                            <option value="{{ $kunci }}" @selected(old('bentuk_badan', $usaha->bentuk_badan) === $kunci)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Menentukan hak atas pembebasan PPh Final Rp500 juta.</p>
                </div>
                <div>
                    <label class="label" for="skala">Skala usaha</label>
                    <select id="skala" name="skala" class="kolom">
                        @foreach (\App\Models\Usaha::SKALA as $kunci => $label)
                            <option value="{{ $kunci }}" @selected(old('skala', $usaha->skala) === $kunci)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="label" for="bidang">Bidang usaha</label>
                <input id="bidang" name="bidang" class="kolom" maxlength="120" value="{{ old('bidang', $usaha->bidang) }}"
                       placeholder="Mis. Toko buah dan sayur segar">
            </div>
        </div>

        <div class="kartu space-y-4 p-5">
            <h2 class="font-medium">Alamat dan kontak</h2>

            <div>
                <label class="label" for="alamat">Alamat</label>
                <input id="alamat" name="alamat" class="kolom" maxlength="200" value="{{ old('alamat', $usaha->alamat) }}">
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="kota">Kota / kabupaten</label>
                    <input id="kota" name="kota" class="kolom" maxlength="60" value="{{ old('kota', $usaha->kota) }}">
                </div>
                <div>
                    <label class="label" for="provinsi">Provinsi</label>
                    <input id="provinsi" name="provinsi" class="kolom" maxlength="60" value="{{ old('provinsi', $usaha->provinsi) }}">
                </div>
                <div>
                    <label class="label" for="kode_pos">Kode pos</label>
                    <input id="kode_pos" name="kode_pos" class="kolom" maxlength="10" value="{{ old('kode_pos', $usaha->kode_pos) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="telepon">Telepon</label>
                    <input id="telepon" name="telepon" class="kolom" maxlength="25" value="{{ old('telepon', $usaha->telepon) }}">
                </div>
                <div>
                    <label class="label" for="email">Surel</label>
                    <input id="email" type="email" name="email" class="kolom" maxlength="180" value="{{ old('email', $usaha->email) }}">
                </div>
            </div>
        </div>

        <div class="kartu space-y-4 p-5">
            <h2 class="font-medium">Legalitas dan perpajakan</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="npwp">NPWP</label>
                    <input id="npwp" name="npwp" class="kolom angka" maxlength="25" value="{{ old('npwp', $usaha->npwp) }}">
                </div>
                <div>
                    <label class="label" for="nib">NIB</label>
                    <input id="nib" name="nib" class="kolom angka" maxlength="30" value="{{ old('nib', $usaha->nib) }}">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="skema_pajak">Skema pajak penghasilan</label>
                    <select id="skema_pajak" name="skema_pajak" class="kolom">
                        <option value="pph_final" @selected(old('skema_pajak', $usaha->skema_pajak) === 'pph_final')>
                            PPh Final UMKM — 0,5% dari omzet
                        </option>
                        <option value="pph_normal" @selected(old('skema_pajak', $usaha->skema_pajak) === 'pph_normal')>
                            Tarif umum — dihitung dari laba
                        </option>
                    </select>
                </div>
                <div>
                    <label class="label" for="tarif_pph_final">Tarif PPh Final (%)</label>
                    <input id="tarif_pph_final" type="number" step="0.01" min="0" max="100" name="tarif_pph_final"
                           class="kolom angka" value="{{ old('tarif_pph_final', $usaha->tarif_pph_final) }}">
                </div>
            </div>

            <div class="rounded-lg bg-slate-50 p-3">
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="pkp" value="1" @checked(old('pkp', $usaha->pkp))
                           class="mt-0.5 rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
                    <span>
                        <span class="font-medium">Sudah dikukuhkan sebagai Pengusaha Kena Pajak (PKP)</span>
                        <span class="block text-xs text-slate-500">
                            Sesudah dicentang, setiap faktur penjualan akan memungut PPN. Usaha yang belum dikukuhkan
                            tetapi memungut PPN melanggar Pasal 14 ayat (1) huruf d UU KUP.
                        </span>
                    </span>
                </label>

                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="tarif_ppn">Tarif PPN (%)</label>
                        <input id="tarif_ppn" type="number" step="0.01" min="0" max="100" name="tarif_ppn"
                               class="kolom angka" value="{{ old('tarif_ppn', $usaha->tarif_ppn) }}">
                    </div>
                    <div>
                        <label class="label" for="pkp_sejak">Dikukuhkan sejak</label>
                        <input id="pkp_sejak" type="date" name="pkp_sejak" class="kolom"
                               value="{{ old('pkp_sejak', $usaha->pkp_sejak?->toDateString()) }}">
                    </div>
                </div>
            </div>
        </div>

        <div class="flex gap-2">
            <button class="tombol-utama">Simpan perubahan</button>
            <a href="{{ route('dasbor') }}" class="tombol-biasa">Kembali</a>
        </div>
    </form>

    {{--
        Menutup pembukuan. Di luar formulir di atas — formulir bersarang tidak
        sah — dan hanya untuk pemilik: admin mengurus segalanya di dalam usaha,
        tetapi tidak mencabut jalan masuk semua orang sekaligus.
    --}}
    @if (($peranAktif ?? null) === 'pemilik')
        <div class="kartu mt-6 border-red-200 p-5">
            <h2 class="font-medium text-red-800">Tutup pembukuan ini</h2>
            <p class="mt-1 text-sm text-slate-600">
                Pembukuan {{ $usaha->nama }} akan hilang dari daftar dan tidak bisa dibuka siapa pun —
                termasuk Anda sendiri saat bekerja sehari-hari. <strong>Datanya tidak dihapus.</strong>
                Seluruh jurnal, faktur, dan foto notanya tetap tersimpan, dan Anda bisa membukanya
                kembali kapan saja dari halaman pemilihan usaha.
            </p>
            <p class="mt-2 text-xs text-slate-500">
                Untuk membuang datanya sungguhan — misalnya karena diminta pemiliknya — kirim surel ke
                <a href="mailto:rapikas@agung.my.id" class="font-medium text-rapi-700 hover:underline">rapikas@agung.my.id</a>
                dari alamat surel pemilik. <a href="{{ route('unduh-data.tampil') }}" class="font-medium text-rapi-700 hover:underline">Unduh datanya</a> lebih dulu. Penghapusan hanya dapat dijalankan dari baris perintah, mencadangkan
                dahulu, dan tidak dapat dibatalkan.
            </p>

            <form method="POST" action="{{ route('usaha.nonaktifkan') }}"
                  class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                <div>
                    <label class="label" for="nama_usaha">Ketik nama usahanya untuk menegaskan</label>
                    <input id="nama_usaha" name="nama_usaha" class="kolom w-80" required autocomplete="off"
                           placeholder="{{ $usaha->nama }}">
                </div>
                <button class="tombol-bahaya">Tutup pembukuan</button>
            </form>
        </div>
    @endif

@endsection
