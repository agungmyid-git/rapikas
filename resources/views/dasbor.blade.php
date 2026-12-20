@extends('layouts.app')
@section('judul', 'Dasbor')
@section('subjudul', 'Ringkasan sampai '.tanggal($sampai))

@section('isi')

    {{-- ------------------------------------------------------- Angka pokok --}}
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @php
            $kartu = [
                ['Uang yang ada', $ringkasan['saldo_kas'], 'Kas, bank, dan dompet digital', null],
                ['Penjualan bulan ini', $ringkasan['penjualan'], 'Sejak '.tanggal($dari, true), $penjualanBulanLalu],
                ['Laba bersih bulan ini', $ringkasan['laba_bersih'], 'Sesudah semua beban', $labaBulanLalu],
                ['Belum ditagih', $ringkasan['piutang'], 'Piutang dari pelanggan', null],
            ];
        @endphp

        @foreach ($kartu as [$judul, $nilai, $catatan, $pembanding])
            <div class="kartu p-4">
                <div class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $judul }}</div>
                <div class="angka mt-1 text-2xl font-semibold {{ $nilai < 0 ? 'text-red-700' : '' }}">
                    Rp {{ rupiah($nilai, 0) }}
                </div>
                <div class="mt-1 flex items-center gap-1.5 text-xs text-slate-500">
                    <span>{{ $catatan }}</span>
                    @if ($pembanding !== null && $pembanding != 0.0)
                        @php $beda = round(($nilai - $pembanding) / abs($pembanding) * 100); @endphp
                        <span class="lencana {{ $beda >= 0 ? 'bg-kas-100 text-kas-800' : 'bg-red-100 text-red-700' }}">
                            {{ $beda >= 0 ? '+' : '' }}{{ $beda }}% vs bulan lalu
                        </span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    {{-- ----------------------------------------------------------- Grafik --}}
    <div class="mt-4 grid gap-4 lg:grid-cols-5">
        <div class="kartu p-4 lg:col-span-3">
            <div class="mb-3 flex items-baseline justify-between gap-2">
                <h2 class="font-medium">Penjualan dan beban</h2>
                <span class="text-xs text-slate-500">6 bulan terakhir</span>
            </div>
            <x-grafik.kolom-bulanan :data="$bulanan" />
        </div>
        <div class="kartu p-4 lg:col-span-2">
            <div class="mb-3 flex items-baseline justify-between gap-2">
                <h2 class="font-medium">Saldo uang</h2>
                <span class="text-xs text-slate-500">30 hari terakhir, semua tempat uang</span>
            </div>
            <x-grafik.garis-saldo :data="$saldoHarian" />
        </div>
    </div>

    @if ($ringkasan['piutang_jatuh_tempo'] > 0)
        <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <strong>Rp {{ rupiah($ringkasan['piutang_jatuh_tempo'], 0) }}</strong> piutang sudah lewat jatuh tempo.
            <a href="{{ route('laporan.umur') }}" class="font-medium underline">Lihat daftarnya</a>
        </div>
    @endif

    <div class="mt-4 grid gap-4 lg:grid-cols-3">

        {{-- ------------------------------------------------- Tempat uang --}}
        <div class="kartu">
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                <h2 class="font-medium">Tempat uang</h2>
                <a href="{{ route('kas.index') }}" class="text-xs text-rapi-700 hover:underline">Semua mutasi</a>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($kas as $k)
                    <div class="flex items-center justify-between px-4 py-2.5 text-sm">
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ $k->nama }}</div>
                            <div class="text-xs text-slate-500">{{ \App\Models\AkunKas::JENIS[$k->jenis] ?? $k->jenis }}</div>
                        </div>
                        <div class="kolom-uang font-medium">{{ rupiah($saldoKas[$k->akun_id] ?? 0, 0) }}</div>
                    </div>
                @endforeach
            </div>
            @if (boleh('admin', 'akuntan', 'kasir'))
                <div class="tanpa-cetak flex gap-2 border-t border-slate-100 p-3">
                    <a href="{{ route('kas.form', 'masuk') }}" class="tombol-hijau flex-1 text-xs">Uang masuk</a>
                    <a href="{{ route('kas.form', 'keluar') }}" class="tombol-biasa flex-1 text-xs">Uang keluar</a>
                </div>
            @endif
        </div>

        {{-- -------------------------------------------------- Jatuh tempo --}}
        <div class="kartu">
            <div class="border-b border-slate-100 px-4 py-3">
                <h2 class="font-medium">Tagihan lewat tempo</h2>
            </div>
            @forelse ($jatuhTempo as $f)
                <a href="{{ route('penjualan.show', $f) }}" class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5 text-sm hover:bg-slate-50">
                    <div class="min-w-0">
                        <div class="truncate font-medium">{{ $f->kontak?->nama ?? '—' }}</div>
                        <div class="text-xs text-red-600">
                            {{ $f->nomor }} &middot; telat {{ (int) $f->jatuh_tempo->diffInDays(now()) }} hari
                        </div>
                    </div>
                    <div class="kolom-uang">{{ rupiah($f->sisa(), 0) }}</div>
                </a>
            @empty
                <x-kosong pesan="Tidak ada tagihan yang lewat tempo." />
            @endforelse
        </div>

        {{-- ------------------------------------------------- Stok menipis --}}
        <div class="kartu">
            <div class="border-b border-slate-100 px-4 py-3">
                <h2 class="font-medium">Stok menipis</h2>
            </div>
            @forelse ($stokMenipis as $b)
                <a href="{{ route('barang.show', $b) }}" class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5 text-sm hover:bg-slate-50">
                    <div class="min-w-0">
                        <div class="truncate font-medium">{{ $b->nama }}</div>
                        <div class="text-xs text-slate-500">{{ $b->kode }}</div>
                    </div>
                    <div class="angka text-right text-amber-700">
                        {{ qty($b->stok) }} {{ $b->satuan }}
                    </div>
                </a>
            @empty
                <x-kosong pesan="Semua stok masih di atas batas minimum." />
            @endforelse
        </div>
    </div>

    {{-- --------------------------------------------------- Penjualan terakhir --}}
    <div class="kartu mt-4">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
            <h2 class="font-medium">Penjualan terakhir</h2>
            <a href="{{ route('penjualan.index') }}" class="text-xs text-rapi-700 hover:underline">Semua penjualan</a>
        </div>
        @if ($terbaru->isEmpty())
            <x-kosong pesan="Belum ada penjualan yang diposting."
                      petunjuk="Mulai dari menu Penjualan untuk mencatat transaksi pertama." />
        @else
            <div class="overflow-x-auto">
                <table class="tabel">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Nomor</th>
                            <th>Pelanggan</th>
                            <th>Cara</th>
                            <th class="text-right">Nilai</th>
                            <th class="text-right">Laba kotor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($terbaru as $f)
                            <tr class="cursor-pointer" onclick="location='{{ route('penjualan.show', $f) }}'">
                                <td class="whitespace-nowrap">{{ tanggal($f->tanggal, true) }}</td>
                                <td class="whitespace-nowrap font-medium">{{ $f->nomor }}</td>
                                <td>{{ $f->kontak?->nama ?? 'Pembeli umum' }}</td>
                                <td><x-status :nilai="$f->statusBayar()" /></td>
                                <td class="kolom-uang">{{ rupiah($f->total, 0) }}</td>
                                <td class="kolom-uang text-slate-600">{{ rupiah($f->labaKotor(), 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

@endsection
