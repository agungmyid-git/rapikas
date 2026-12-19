@extends('layouts.app')

@php $jual = $jenis === 'penjualan'; @endphp

@section('judul', $retur->nomor)
@section('subjudul', ($jual ? 'Retur penjualan' : 'Retur pembelian').' atas '.($asal?->nomor ?? '—'))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

<div class="mx-auto max-w-3xl space-y-4">

    <x-kepala-laporan :judul="$jual ? 'BUKTI RETUR PENJUALAN' : 'BUKTI RETUR PEMBELIAN'"
                      :periode="$retur->nomor" />

    <div class="kartu p-5">
        <div class="flex items-start justify-between gap-4">
            <div>
                <div class="text-xs uppercase tracking-wide text-slate-500">
                    {{ $jual ? 'Barang kembali dari pelanggan' : 'Barang dikembalikan kepada pemasok' }}
                </div>
                <div class="mt-0.5 text-xl font-semibold">{{ $retur->nomor }}</div>
            </div>
            <x-status :nilai="$retur->status" />
        </div>

        <div class="angka mt-4 text-3xl font-bold">Rp {{ rupiah($retur->total) }}</div>
        <div class="mt-1 text-sm italic text-slate-500">
            {{ ucfirst(terbilang((float) $retur->total)) }} rupiah
        </div>

        <dl class="mt-5 grid gap-x-6 gap-y-3 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-xs uppercase tracking-wide text-slate-500">Tanggal</dt>
                <dd>{{ tanggal($retur->tanggal) }}</dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-slate-500">Dokumen asal</dt>
                <dd>
                    @if ($asal)
                        <a href="{{ route($jual ? 'penjualan.show' : 'pembelian.show', $asal) }}"
                           class="font-medium text-rapi-700 hover:underline">{{ $asal->nomor }}</a>
                        <span class="text-slate-500">&middot; {{ tanggal($asal->tanggal, true) }}</span>
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-slate-500">{{ $jual ? 'Pelanggan' : 'Pemasok' }}</dt>
                <dd>{{ $retur->kontak?->nama ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-slate-500">Cara pengembalian</dt>
                <dd>
                    @if ($retur->uangKembali())
                        {{ $jual ? 'Uang dikembalikan lewat' : 'Uang diterima di' }}
                        {{ $retur->akunKas?->label() }}
                    @else
                        {{ $jual ? 'Memotong sisa tagihan' : 'Memotong sisa utang' }}
                    @endif
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs uppercase tracking-wide text-slate-500">Alasan</dt>
                <dd>{{ $retur->alasan }}</dd>
            </div>
        </dl>

        @unless ($retur->berlaku())
            <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
                Dibatalkan: {{ $retur->alasan_batal }}
            </div>
        @endunless
    </div>

    {{-- ---------------------------------------------------------- Rincian --}}
    <div class="kartu overflow-hidden">
        <div class="border-b border-slate-100 px-4 py-3 font-medium">Barang yang dikembalikan</div>

        <div class="overflow-x-auto">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Barang</th>
                        <th class="text-right">Jumlah</th>
                        <th class="text-right">Harga</th>
                        <th class="text-right">Nilai</th>
                        <th class="text-right">Harga pokok</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($retur->baris as $b)
                        <tr>
                            <td>{{ $b->deskripsi }}</td>
                            <td class="angka text-right">{{ qty($b->qty) }} {{ $b->satuan }}</td>
                            <td class="kolom-uang">{{ rupiah($b->harga) }}</td>
                            <td class="kolom-uang font-medium">{{ rupiah($b->jumlah) }}</td>
                            <td class="kolom-uang text-slate-600">
                                {{ (float) $b->hpp_total > 0 ? rupiah($b->hpp_total) : '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <dl class="space-y-1 border-t border-slate-100 p-4 text-sm">
            <div class="flex justify-between">
                <dt>Dasar pengenaan</dt>
                <dd class="kolom-uang">{{ rupiah($retur->subtotal) }}</dd>
            </div>
            @if ((float) $retur->ppn > 0)
                <div class="flex justify-between text-slate-600">
                    <dt>PPN yang ikut dikembalikan</dt>
                    <dd class="kolom-uang">{{ rupiah($retur->ppn) }}</dd>
                </div>
            @endif
            <div class="flex justify-between border-t-2 border-slate-300 pt-1.5 text-base font-semibold">
                <dt>NILAI RETUR</dt>
                <dd class="kolom-uang">{{ rupiah($retur->total) }}</dd>
            </div>
        </dl>

        @if ((float) $retur->total_hpp > 0)
            <p class="border-t border-slate-100 px-4 py-2 text-xs text-slate-500">
                Harga pokok Rp {{ rupiah($retur->total_hpp) }} diambil dari
                {{ $jual ? 'harga pokok saat barang itu dijual' : 'biaya perolehan saat barang itu dibeli' }},
                bukan dari rata-rata yang berlaku sekarang.
            </p>
        @endif
    </div>

    {{-- ----------------------------------------------------------- Jurnal --}}
    @if ($retur->jurnal)
        <div class="kartu overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                <h2 class="font-medium">Jurnal yang terbentuk</h2>
                <a href="{{ route('jurnal.show', $retur->jurnal) }}" class="text-xs text-rapi-700 hover:underline">
                    {{ $retur->jurnal->nomor }}
                </a>
            </div>
            <table class="tabel">
                <thead>
                    <tr><th>Akun</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr>
                </thead>
                <tbody>
                    @foreach ($retur->jurnal->baris as $b)
                        <tr>
                            <td>
                                {{ $b->akun->kode }} — {{ $b->akun->nama }}
                                @if ($b->keterangan)
                                    <span class="block text-xs text-slate-500">{{ $b->keterangan }}</span>
                                @endif
                            </td>
                            <td class="kolom-uang">{{ (float) $b->debit != 0.0 ? rupiah($b->debit) : '' }}</td>
                            <td class="kolom-uang">{{ (float) $b->kredit != 0.0 ? rupiah($b->kredit) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <x-lampiran :objek="$retur" judul="Bukti retur" />

    {{-- ------------------------------------------------------------- Aksi --}}
    <div class="tanpa-cetak flex flex-wrap gap-2">
        @if ($retur->berlaku() && boleh('admin', 'akuntan'))
            <form method="POST"
                  action="{{ route($jual ? 'retur.jual.batal' : 'retur.beli.batal', $retur) }}"
                  class="flex flex-wrap items-end gap-2"
                  onsubmit="return confirm('Batalkan retur ini? Stok dan sisa tagihannya akan dipulihkan.')">
                @csrf
                <div>
                    <label class="label" for="alasan">Alasan pembatalan</label>
                    <input id="alasan" name="alasan" class="kolom w-72" required maxlength="200">
                </div>
                <button class="tombol-bahaya">Batalkan retur</button>
            </form>
        @endif

        <a href="{{ route('retur.index', ['jenis' => $jenis]) }}" class="tombol-biasa">Kembali ke daftar</a>
    </div>
</div>

@endsection
