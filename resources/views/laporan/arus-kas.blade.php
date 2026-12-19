@extends('layouts.app')
@section('judul', 'Laporan Arus Kas')
@section('subjudul', tanggal($dari).' sampai '.tanggal($sampai))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('laporan.arus-kas')">
        <div>
            <label class="label" for="dari">Dari tanggal</label>
            <input id="dari" type="date" name="dari" value="{{ $dari }}" class="kolom">
        </div>
        <div>
            <label class="label" for="sampai">Sampai tanggal</label>
            <input id="sampai" type="date" name="sampai" value="{{ $sampai }}" class="kolom">
        </div>
    </x-penyaring>

    <x-kepala-laporan judul="LAPORAN ARUS KAS"
                      :periode="'Periode '.tanggal($dari).' sampai '.tanggal($sampai)" />

    <div class="mb-4 grid gap-3 sm:grid-cols-4">
        @foreach ([
            ['Saldo awal', $data['saldo_awal'], 'text-slate-800'],
            ['Uang masuk', $data['total_masuk'], 'text-kas-700'],
            ['Uang keluar', $data['total_keluar'], 'text-red-700'],
            ['Saldo akhir', $data['saldo_akhir'], 'text-slate-800'],
        ] as [$label, $nilai, $warna])
            <div class="kartu p-3">
                <div class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</div>
                <div class="angka mt-0.5 text-lg font-semibold {{ $warna }}">Rp {{ rupiah($nilai, 0) }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="kartu overflow-hidden">
            <div class="border-b border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold">Uang masuk dari</div>
            <table class="tabel">
                <tbody>
                    @forelse ($data['masuk'] as $m)
                        <tr>
                            <td class="px-3 py-1.5">{{ $m->nama }}</td>
                            <td class="kolom-uang">{{ rupiah($m->jumlah) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="px-3 py-3 text-slate-400">Tidak ada penerimaan pada periode ini.</td></tr>
                    @endforelse
                    <x-baris-total label="Jumlah uang masuk" :nilai="$data['total_masuk']" tebal garis />
                </tbody>
            </table>
        </div>

        <div class="kartu overflow-hidden">
            <div class="border-b border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold">Uang keluar untuk</div>
            <table class="tabel">
                <tbody>
                    @forelse ($data['keluar'] as $m)
                        <tr>
                            <td class="px-3 py-1.5">{{ $m->nama }}</td>
                            <td class="kolom-uang">{{ rupiah($m->jumlah) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="px-3 py-3 text-slate-400">Tidak ada pengeluaran pada periode ini.</td></tr>
                    @endforelse
                    <x-baris-total label="Jumlah uang keluar" :nilai="$data['total_keluar']" tebal garis />
                </tbody>
            </table>
        </div>
    </div>

    <p class="mt-4 text-xs text-slate-500">
        Disusun dengan metode langsung. Pemindahan uang antar kas dan rekening sendiri tidak dihitung sebagai
        penerimaan maupun pengeluaran. SAK EMKM tidak mewajibkan laporan ini; ia disediakan sebagai laporan
        pendukung untuk mengelola usaha sehari-hari.
    </p>

@endsection
