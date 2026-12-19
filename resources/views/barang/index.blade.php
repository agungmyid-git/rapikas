@extends('layouts.app')
@section('judul', 'Barang & Jasa')
@section('subjudul', 'Nilai persediaan tercatat Rp '.rupiah($nilaiPersediaan, 0))

@section('aksi')
    @if (boleh('admin', 'akuntan', 'kasir'))
        <a href="{{ route('barang.create') }}" class="tombol-utama tanpa-cetak text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Tambah
        </a>
    @endif
@endsection

@section('isi')

    <x-penyaring :aksi="route('barang.index')">
        <div>
            <label class="label" for="cari">Cari</label>
            <input id="cari" name="cari" class="kolom" placeholder="Nama, kode, atau barcode" value="{{ request('cari') }}">
        </div>
        <div>
            <label class="label" for="kategori">Kategori</label>
            <select id="kategori" name="kategori" class="kolom">
                <option value="">Semua</option>
                @foreach ($kategori as $k)
                    <option value="{{ $k->id }}" @selected(request()->integer('kategori') === $k->id)>{{ $k->nama }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="jenis">Jenis</label>
            <select id="jenis" name="jenis" class="kolom">
                <option value="">Semua</option>
                <option value="barang" @selected(request('jenis') === 'barang')>Barang berstok</option>
                <option value="jasa" @selected(request('jenis') === 'jasa')>Jasa</option>
            </select>
        </div>
        <label class="flex items-center gap-2 pb-2 text-sm">
            <input type="checkbox" name="menipis" value="1" @checked(request('menipis'))
                   class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
            Hanya yang stoknya menipis
        </label>
        <label class="flex items-center gap-2 pb-2 text-sm">
            <input type="checkbox" name="nonaktif" value="1" @checked(request('nonaktif'))
                   class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
            Termasuk nonaktif
        </label>
    </x-penyaring>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Kategori</th>
                    <th class="text-right">Stok</th>
                    <th class="text-right">Harga pokok</th>
                    <th class="text-right">Harga jual</th>
                    <th class="text-right">Margin</th>
                    <th class="text-right">Nilai persediaan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $b)
                    <tr class="cursor-pointer {{ $b->aktif ? '' : 'opacity-50' }}"
                        onclick="location='{{ route('barang.show', $b) }}'">
                        <td class="whitespace-nowrap font-medium">{{ $b->kode }}</td>
                        <td>
                            {{ $b->nama }}
                            @if ($b->jenis === 'jasa')
                                <span class="lencana ml-1 bg-slate-100 text-slate-600">jasa</span>
                            @endif
                            @if (! $b->aktif)
                                <span class="lencana ml-1 bg-slate-200 text-slate-600">nonaktif</span>
                            @endif
                        </td>
                        <td>{{ $b->kategori?->nama ?? '—' }}</td>
                        <td class="angka text-right {{ $b->stokMenipis() ? 'font-medium text-amber-700' : '' }}">
                            @if ($b->dicatatStoknya())
                                {{ qty($b->stok) }} {{ $b->satuan }}
                                @if ($b->stokMenipis())
                                    <span class="block text-xs">min {{ qty($b->stok_minimum) }}</span>
                                @endif
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="kolom-uang text-slate-600">
                            {{ $b->dicatatStoknya() ? rupiah($b->hpp_rata2, 0) : '—' }}
                        </td>
                        <td class="kolom-uang">{{ rupiah($b->harga_jual, 0) }}</td>
                        <td class="angka text-right text-slate-600">
                            {{ $b->marginPersen() !== null ? $b->marginPersen().'%' : '—' }}
                        </td>
                        <td class="kolom-uang">
                            {{ $b->dicatatStoknya() ? rupiah($b->nilai_persediaan, 0) : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <x-kosong pesan="Belum ada barang atau jasa."
                                      petunjuk="Barang berstok akan menghitung harga pokok penjualan sendiri saat terjual." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="tanpa-cetak mt-4">{{ $daftar->links() }}</div>

@endsection
