@extends('layouts.app')
@section('judul', 'Laba per Barang')
@section('subjudul', tanggal($dari).' sampai '.tanggal($sampai))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('laporan.laba-barang')">
        <div>
            <label class="label" for="dari">Dari tanggal</label>
            <input id="dari" type="date" name="dari" value="{{ $dari }}" class="kolom">
        </div>
        <div>
            <label class="label" for="sampai">Sampai tanggal</label>
            <input id="sampai" type="date" name="sampai" value="{{ $sampai }}" class="kolom">
        </div>
    </x-penyaring>

    <x-kepala-laporan judul="LABA PER BARANG"
                      :periode="'Periode '.tanggal($dari).' sampai '.tanggal($sampai)" />

    <p class="tanpa-cetak mb-3 text-sm text-slate-600">
        Barang yang paling laku belum tentu barang yang paling menguntungkan. Urutan di bawah menurut laba,
        bukan menurut jumlah terjual.
    </p>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Barang</th>
                    <th class="text-right">Terjual</th>
                    <th class="text-right">Penjualan</th>
                    <th class="text-right">Harga pokok</th>
                    <th class="text-right">Laba kotor</th>
                    <th class="text-right">Margin</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($baris as $b)
                    <tr>
                        <td class="whitespace-nowrap font-medium">{{ $b->kode }}</td>
                        <td>{{ $b->nama }}</td>
                        <td class="angka text-right">{{ qty($b->qty) }} {{ $b->satuan }}</td>
                        <td class="kolom-uang">{{ rupiah($b->penjualan) }}</td>
                        <td class="kolom-uang text-slate-600">{{ rupiah($b->hpp) }}</td>
                        <td class="kolom-uang font-medium {{ $b->laba < 0 ? 'text-red-700' : '' }}">{{ rupiah($b->laba) }}</td>
                        <td class="angka text-right {{ $b->margin !== null && $b->margin < 0 ? 'text-red-700' : 'text-slate-600' }}">
                            {{ $b->margin !== null ? $b->margin.'%' : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <x-kosong pesan="Belum ada penjualan barang pada periode ini."
                                      petunjuk="Hanya faktur yang sudah diposting yang dihitung." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if ($baris->isNotEmpty())
                <tfoot>
                    <tr class="border-t-2 border-slate-300 font-semibold">
                        <td colspan="3" class="px-3 py-2">JUMLAH</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah($baris->sum('penjualan')) }}</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah($baris->sum('hpp')) }}</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah($baris->sum('laba')) }}</td>
                        <td class="angka px-3 py-2 text-right">
                            @php $totalJual = (float) $baris->sum('penjualan'); @endphp
                            {{ $totalJual > 0 ? round($baris->sum('laba') / $totalJual * 100, 1).'%' : '—' }}
                        </td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

@endsection
