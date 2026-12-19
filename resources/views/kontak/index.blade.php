@extends('layouts.app')
@section('judul', 'Pelanggan & Pemasok')

@section('aksi')
    @if (boleh('admin', 'akuntan', 'kasir'))
        <a href="{{ route('kontak.create') }}" class="tombol-utama tanpa-cetak text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Tambah
        </a>
    @endif
@endsection

@section('isi')

    <x-penyaring :aksi="route('kontak.index')">
        <div>
            <label class="label" for="cari">Cari</label>
            <input id="cari" name="cari" class="kolom" placeholder="Nama, kode, atau telepon" value="{{ request('cari') }}">
        </div>
        <div>
            <label class="label" for="jenis">Jenis</label>
            <select id="jenis" name="jenis" class="kolom">
                <option value="">Semua</option>
                <option value="pelanggan" @selected(request('jenis') === 'pelanggan')>Pelanggan</option>
                <option value="pemasok" @selected(request('jenis') === 'pemasok')>Pemasok</option>
                <option value="karyawan" @selected(request('jenis') === 'karyawan')>Karyawan</option>
            </select>
        </div>
        <label class="flex items-center gap-2 pb-2 text-sm">
            <input type="checkbox" name="nonaktif" value="1" @checked(request('nonaktif'))
                   class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
            Termasuk yang nonaktif
        </label>
    </x-penyaring>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Jenis</th>
                    <th>Telepon</th>
                    <th>Kota</th>
                    <th class="text-right">Piutang</th>
                    <th class="text-right">Utang</th>
                    <th class="w-24"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $k)
                    @php
                        $piutang = $k->sisaPiutang();
                        $utang = $k->sisaUtang();
                    @endphp
                    <tr class="{{ $k->aktif ? '' : 'opacity-50' }}">
                        <td class="whitespace-nowrap">{{ $k->kode ?: '—' }}</td>
                        <td>
                            <span class="font-medium">{{ $k->nama }}</span>
                            @if (! $k->aktif)
                                <span class="lencana ml-1 bg-slate-200 text-slate-600">nonaktif</span>
                            @endif
                            @if ($k->nama_kontak)
                                <span class="block text-xs text-slate-500">c.p. {{ $k->nama_kontak }}</span>
                            @endif
                        </td>
                        <td>{{ \App\Models\Kontak::JENIS[$k->jenis] ?? $k->jenis }}</td>
                        <td class="whitespace-nowrap">{{ $k->telepon ?: '—' }}</td>
                        <td>{{ $k->kota ?: '—' }}</td>
                        <td class="kolom-uang {{ $piutang > 0 ? 'text-amber-700' : 'text-slate-400' }}">
                            {{ $piutang > 0 ? rupiah($piutang) : '—' }}
                        </td>
                        <td class="kolom-uang {{ $utang > 0 ? 'text-amber-700' : 'text-slate-400' }}">
                            {{ $utang > 0 ? rupiah($utang) : '—' }}
                        </td>
                        <td class="tanpa-cetak whitespace-nowrap text-right">
                            @if (boleh('admin', 'akuntan', 'kasir'))
                                <a href="{{ route('kontak.edit', $k) }}" class="text-xs text-rapi-700 hover:underline">Ubah</a>
                                <form method="POST" action="{{ route('kontak.destroy', $k) }}" class="ml-2 inline"
                                      onsubmit="return confirm('Hapus atau nonaktifkan {{ $k->nama }}?')">
                                    @csrf @method('DELETE')
                                    <button class="text-xs text-red-700 hover:underline">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <x-kosong pesan="Belum ada pelanggan atau pemasok."
                                      petunjuk="Penjualan tunai tidak wajib menyebut pelanggan; yang kredit wajib." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="tanpa-cetak mt-4">{{ $daftar->links() }}</div>

@endsection
