@extends('layouts.app')
@section('judul', $jenis === 'piutang' ? 'Umur Piutang' : 'Umur Utang')
@section('subjudul', 'Per '.tanggal($per))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('laporan.umur')">
        <div>
            <label class="label" for="jenis">Laporan</label>
            <select id="jenis" name="jenis" class="kolom">
                <option value="piutang" @selected($jenis === 'piutang')>Piutang — yang belum dibayar pelanggan</option>
                <option value="utang" @selected($jenis === 'utang')>Utang — yang belum kita bayar ke pemasok</option>
            </select>
        </div>
        <div>
            <label class="label" for="per">Per tanggal</label>
            <input id="per" type="date" name="per" value="{{ $per }}" class="kolom">
        </div>
    </x-penyaring>

    <x-kepala-laporan :judul="$jenis === 'piutang' ? 'DAFTAR UMUR PIUTANG' : 'DAFTAR UMUR UTANG'"
                      :periode="'Per '.tanggal($per)" />

    @php
        $kolom = [
            'belum' => 'Belum jatuh tempo',
            '1_30' => 'Lewat 1–30 hari',
            '31_60' => 'Lewat 31–60 hari',
            '61_90' => 'Lewat 61–90 hari',
            'di_atas_90' => 'Lewat di atas 90 hari',
        ];
    @endphp

    <div class="mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
        @foreach ($kolom as $kunci => $label)
            @php $nilai = $data['ember'][$kunci]; @endphp
            <div class="kartu p-3 {{ $kunci === 'di_atas_90' && $nilai > 0 ? 'border-red-300 bg-red-50' : '' }}">
                <div class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</div>
                <div class="angka mt-0.5 font-semibold {{ $kunci === 'di_atas_90' && $nilai > 0 ? 'text-red-700' : '' }}">
                    Rp {{ rupiah($nilai, 0) }}
                </div>
            </div>
        @endforeach
    </div>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Nomor</th>
                    <th>{{ $jenis === 'piutang' ? 'Pelanggan' : 'Pemasok' }}</th>
                    <th>Jatuh tempo</th>
                    <th class="text-right">Lewat</th>
                    <th class="text-right">Sisa</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data['baris'] as $b)
                    <tr class="{{ $b->kolom === 'di_atas_90' ? 'bg-red-50/60' : '' }}">
                        <td class="whitespace-nowrap">{{ tanggal($b->dokumen->tanggal, true) }}</td>
                        <td class="whitespace-nowrap font-medium">
                            <a href="{{ route($jenis === 'piutang' ? 'penjualan.show' : 'pembelian.show', $b->dokumen) }}"
                               class="text-rapi-700 hover:underline">{{ $b->dokumen->nomor }}</a>
                        </td>
                        <td>{{ $b->kontak }}</td>
                        <td class="whitespace-nowrap">{{ tanggal($b->dokumen->jatuh_tempo, true) }}</td>
                        <td class="angka text-right {{ $b->lewat_hari > 0 ? 'text-red-700' : 'text-slate-400' }}">
                            {{ $b->lewat_hari > 0 ? $b->lewat_hari.' hari' : '—' }}
                        </td>
                        <td class="kolom-uang font-medium">{{ rupiah($b->sisa) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-kosong :pesan="$jenis === 'piutang'
                                ? 'Tidak ada piutang yang belum dibayar.'
                                : 'Tidak ada utang yang belum dibayar.'" />
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if ($data['baris']->isNotEmpty())
                <tfoot>
                    <tr class="border-t-2 border-slate-300 font-semibold">
                        <td colspan="5" class="px-3 py-2">JUMLAH</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah($data['total']) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

@endsection
