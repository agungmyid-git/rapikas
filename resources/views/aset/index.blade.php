@extends('layouts.app')
@section('judul', 'Aset Tetap')
@section('subjudul', 'Peralatan, kendaraan, dan bangunan yang dipakai bertahun-tahun')

@section('aksi')
    @if (boleh('admin', 'akuntan'))
        <a href="{{ route('aset.form') }}" class="tombol-utama tanpa-cetak text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Tambah aset
        </a>
    @endif
@endsection

@section('isi')

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="kartu p-3">
            <div class="text-xs uppercase tracking-wide text-slate-500">Harga perolehan</div>
            <div class="angka mt-0.5 text-lg font-semibold">Rp {{ rupiah($totalPerolehan, 0) }}</div>
        </div>
        <div class="kartu p-3">
            <div class="text-xs uppercase tracking-wide text-slate-500">Akumulasi penyusutan</div>
            <div class="angka mt-0.5 text-lg font-semibold text-slate-600">
                Rp {{ rupiah($totalPerolehan - $totalNilaiBuku, 0) }}
            </div>
        </div>
        <div class="kartu p-3">
            <div class="text-xs uppercase tracking-wide text-slate-500">Nilai buku</div>
            <div class="angka mt-0.5 text-lg font-semibold">Rp {{ rupiah($totalNilaiBuku, 0) }}</div>
        </div>
    </div>

    {{-- Penyusutan bulanan. Dijadikan satu bukti jurnal untuk semua aset. --}}
    @if (boleh('admin', 'akuntan') && $periode->isNotEmpty())
        <form method="POST" action="{{ route('aset.susutkan') }}"
              class="kartu tanpa-cetak mb-4 flex flex-wrap items-end gap-3 p-4">
            @csrf
            <div>
                <label class="label" for="periode_id">Hitung penyusutan untuk bulan</label>
                <select id="periode_id" name="periode_id" class="kolom">
                    @foreach ($periode as $p)
                        <option value="{{ $p->id }}" @selected($loop->first)>{{ $p->nama }}</option>
                    @endforeach
                </select>
            </div>
            <button class="tombol-utama">Hitung penyusutan</button>
            <p class="pb-2 text-xs text-slate-500">
                Garis lurus, dimulai bulan sesudah perolehan. Satu aset hanya dihitung sekali per bulan.
            </p>
        </form>
    @endif

    <x-penyaring :aksi="route('aset.index')">
        <div>
            <label class="label" for="cari">Cari</label>
            <input id="cari" name="cari" class="kolom" value="{{ request('cari') }}">
        </div>
        <div>
            <label class="label" for="status">Status</label>
            <select id="status" name="status" class="kolom">
                <option value="">Semua</option>
                <option value="aktif" @selected(request('status') === 'aktif')>Masih dipakai</option>
                <option value="dilepas" @selected(request('status') === 'dilepas')>Sudah dilepas</option>
            </select>
        </div>
    </x-penyaring>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama aset</th>
                    <th>Diperoleh</th>
                    <th class="text-right">Harga perolehan</th>
                    <th class="text-right">Per bulan</th>
                    <th class="text-right">Akumulasi</th>
                    <th class="text-right">Nilai buku</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $a)
                    <tr class="cursor-pointer" onclick="location='{{ route('aset.show', $a) }}'">
                        <td class="whitespace-nowrap font-medium">{{ $a->kode }}</td>
                        <td>
                            {{ $a->nama }}
                            @if ($a->kategori)
                                <span class="block text-xs text-slate-500">{{ $a->kategori }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">{{ tanggal($a->tanggal_perolehan, true) }}</td>
                        <td class="kolom-uang">{{ rupiah($a->harga_perolehan, 0) }}</td>
                        <td class="kolom-uang text-slate-600">{{ rupiah($a->penyusutanPerBulan(), 0) }}</td>
                        <td class="kolom-uang text-slate-600">{{ rupiah($a->akumulasi, 0) }}</td>
                        <td class="kolom-uang font-medium">{{ rupiah($a->nilaiBuku(), 0) }}</td>
                        <td>
                            <x-status :nilai="$a->status" />
                            @if ($a->status === 'aktif' && $a->tersusutPenuh())
                                <span class="lencana ml-1 bg-slate-100 text-slate-600">tersusut penuh</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <x-kosong pesan="Belum ada aset tetap."
                                      petunjuk="Etalase, kulkas, motor, dan barang lain yang dipakai bertahun-tahun dicatat di sini, bukan sebagai beban sekali habis." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

@endsection
