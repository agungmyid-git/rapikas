@extends('layouts.app')
@section('judul', 'Pembayaran')
@section('subjudul', 'Pelunasan faktur penjualan dan tagihan pembelian')

@section('aksi')
    @if (boleh('admin', 'akuntan', 'kasir'))
        <a href="{{ route('pembayaran.form', 'masuk') }}" class="tombol-hijau tanpa-cetak text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Terima pembayaran
        </a>
        <a href="{{ route('pembayaran.form', 'keluar') }}" class="tombol-biasa tanpa-cetak text-xs">Bayar pemasok</a>
    @endif
@endsection

@section('isi')

    <div class="tanpa-cetak mb-4 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
        Halaman ini hanya untuk <strong>melunasi faktur</strong>. Uang masuk atau keluar yang bukan pelunasan —
        bayar listrik, setor modal, ambil prive — dicatat di
        <a href="{{ route('kas.index') }}" class="text-rapi-700 underline">Kas &amp; Bank</a>.
    </div>

    <x-penyaring :aksi="route('pembayaran.index')">
        <div>
            <label class="label" for="arah">Jenis</label>
            <select id="arah" name="arah" class="kolom">
                <option value="">Semua</option>
                <option value="masuk" @selected(request('arah') === 'masuk')>Diterima dari pelanggan</option>
                <option value="keluar" @selected(request('arah') === 'keluar')>Dibayarkan ke pemasok</option>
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
                    <th>Pihak</th>
                    <th>Tempat uang</th>
                    <th>Cara</th>
                    <th>Status</th>
                    <th class="text-right">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $p)
                    <tr class="cursor-pointer" onclick="location='{{ route('pembayaran.show', $p) }}'">
                        <td class="whitespace-nowrap">{{ tanggal($p->tanggal, true) }}</td>
                        <td class="whitespace-nowrap font-medium">{{ $p->nomor }}</td>
                        <td>{{ $p->kontak?->nama ?? '—' }}</td>
                        <td>{{ $p->akunKas?->nama }}</td>
                        <td>{{ \App\Models\Pembayaran::METODE[$p->metode] ?? $p->metode }}</td>
                        <td><x-status :nilai="$p->status" /></td>
                        <td class="kolom-uang font-medium {{ $p->arah === 'masuk' ? 'text-kas-700' : 'text-red-700' }}">
                            {{ $p->arah === 'masuk' ? '+' : '−' }}{{ rupiah($p->jumlah) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <x-kosong pesan="Belum ada pembayaran tercatat."
                                      petunjuk="Pembayaran muncul di sini setelah ada faktur kredit yang dilunasi." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="tanpa-cetak mt-4">{{ $daftar->links() }}</div>

@endsection
