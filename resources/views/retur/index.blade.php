@extends('layouts.app')
@section('judul', 'Retur')
@section('subjudul', 'Barang yang dikembalikan pelanggan maupun kepada pemasok')

@section('isi')

@php $jual = $jenis === 'penjualan'; @endphp

<div class="tanpa-cetak mb-4 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
    Retur selalu dimulai dari dokumen asalnya — buka faktur penjualan atau tagihan pembeliannya, lalu tekan
    <strong>Buat retur</strong> di sana. Tanpa dokumen asal, harga pokok barang yang kembali tidak diketahui
    dan tidak ada batas berapa banyak yang boleh dikembalikan.
</div>

<x-penyaring :aksi="route('retur.index')">
    <div>
        <label class="label" for="jenis">Jenis retur</label>
        <select id="jenis" name="jenis" class="kolom">
            <option value="penjualan" @selected($jual)>Retur penjualan — barang kembali dari pelanggan</option>
            <option value="pembelian" @selected(! $jual)>Retur pembelian — barang dikembalikan ke pemasok</option>
        </select>
    </div>
    <div>
        <label class="label" for="cari">Cari</label>
        <input id="cari" name="cari" class="kolom" placeholder="Nomor atau alasan" value="{{ request('cari') }}">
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
                <th>Atas dokumen</th>
                <th>{{ $jual ? 'Pelanggan' : 'Pemasok' }}</th>
                <th>Alasan</th>
                <th>Cara</th>
                <th>Status</th>
                <th class="text-right">Nilai</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($daftar as $r)
                @php $asal = $jual ? $r->penjualan : $r->pembelian; @endphp
                <tr class="cursor-pointer {{ $r->berlaku() ? '' : 'opacity-60' }}"
                    onclick="location='{{ route($jual ? 'retur.jual.show' : 'retur.beli.show', $r) }}'">
                    <td class="whitespace-nowrap">{{ tanggal($r->tanggal, true) }}</td>
                    <td class="whitespace-nowrap font-medium">{{ $r->nomor }}</td>
                    <td class="whitespace-nowrap text-slate-600">{{ $asal?->nomor ?? '—' }}</td>
                    <td>{{ $r->kontak?->nama ?? '—' }}</td>
                    <td class="text-slate-600">{{ $r->alasan }}</td>
                    <td class="whitespace-nowrap text-xs">
                        {{ $r->uangKembali() ? 'Uang kembali' : 'Potong tagihan' }}
                    </td>
                    <td><x-status :nilai="$r->status" /></td>
                    <td class="kolom-uang font-medium">{{ rupiah($r->total) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8">
                        <x-kosong :pesan="$jual
                            ? 'Belum ada retur penjualan.'
                            : 'Belum ada retur pembelian.'"
                            petunjuk="Semoga memang tidak pernah perlu." />
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="tanpa-cetak mt-4">{{ $daftar->links() }}</div>

@endsection
