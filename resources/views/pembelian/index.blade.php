@extends('layouts.app')
@section('judul', 'Pembelian')
@section('subjudul', 'Tagihan dari pemasok')

@section('aksi')
    @if (boleh('admin', 'akuntan', 'kasir'))
        <a href="{{ route('pembelian.form') }}" class="tombol-utama tanpa-cetak text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Pembelian baru
        </a>
    @endif
@endsection

@section('isi')

    <x-penyaring :aksi="route('pembelian.index')">
        <div>
            <label class="label" for="cari">Cari nomor / nota</label>
            <input id="cari" name="cari" class="kolom" value="{{ request('cari') }}">
        </div>
        <div>
            <label class="label" for="kontak">Pemasok</label>
            <select id="kontak" name="kontak" class="kolom">
                <option value="">Semua</option>
                @foreach ($kontak as $k)
                    <option value="{{ $k->id }}" @selected(request()->integer('kontak') === $k->id)>{{ $k->nama }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="status">Status</label>
            <select id="status" name="status" class="kolom">
                <option value="">Semua</option>
                <option value="draf" @selected(request('status') === 'draf')>Draf</option>
                <option value="diposting" @selected(request('status') === 'diposting')>Diposting</option>
                <option value="dibatalkan" @selected(request('status') === 'dibatalkan')>Dibatalkan</option>
            </select>
        </div>
        <div>
            <label class="label" for="bayar">Pelunasan</label>
            <select id="bayar" name="bayar" class="kolom">
                <option value="">Semua</option>
                <option value="belum" @selected(request('bayar') === 'belum')>Belum lunas</option>
            </select>
        </div>
        <div>
            <label class="label" for="dari">Dari</label>
            <input id="dari" type="date" name="dari" class="kolom" value="{{ request('dari') }}">
        </div>
        <div>
            <label class="label" for="sampai">Sampai</label>
            <input id="sampai" type="date" name="sampai" class="kolom" value="{{ request('sampai') }}">
        </div>
    </x-penyaring>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Nomor</th>
                    <th>Pemasok</th>
                    <th>No. nota</th>
                    <th>Status</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Sisa</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $t)
                    <tr class="cursor-pointer" onclick="location='{{ route('pembelian.show', $t) }}'">
                        <td class="whitespace-nowrap">{{ tanggal($t->tanggal, true) }}</td>
                        <td class="whitespace-nowrap font-medium">{{ $t->nomor }}</td>
                        <td>{{ $t->kontak?->nama ?? '—' }}</td>
                        <td class="text-slate-500">{{ $t->referensi ?: '—' }}</td>
                        <td>
                            @if ($t->status === 'diposting')
                                <x-status :nilai="$t->statusBayar()" />
                                @if ($t->terlambat())
                                    <span class="lencana ml-1 bg-red-100 text-red-700">lewat tempo</span>
                                @endif
                            @else
                                <x-status :nilai="$t->status" />
                            @endif
                        </td>
                        <td class="kolom-uang font-medium">{{ rupiah($t->total) }}</td>
                        <td class="kolom-uang {{ $t->sisa() > 0 ? 'text-amber-700' : 'text-slate-400' }}">
                            {{ $t->status === 'diposting' && $t->sisa() > 0 ? rupiah($t->sisa()) : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <x-kosong pesan="Belum ada pembelian."
                                      petunjuk="Catat kulakan barang dagangan maupun pembelian keperluan usaha dari sini." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="tanpa-cetak mt-4">{{ $daftar->links() }}</div>

@endsection
