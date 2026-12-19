@extends('layouts.app')
@section('judul', 'Kas & Bank')
@section('subjudul', 'Uang masuk, uang keluar, dan pindah antar tempat uang')

@section('aksi')
    @if (boleh('admin', 'akuntan', 'kasir'))
        <a href="{{ route('kas.form', 'masuk') }}" class="tombol-hijau tanpa-cetak text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Uang masuk
        </a>
        <a href="{{ route('kas.form', 'keluar') }}" class="tombol-biasa tanpa-cetak text-xs">Uang keluar</a>
        <a href="{{ route('kas.form', 'transfer') }}" class="tombol-biasa tanpa-cetak text-xs">Transfer</a>
    @endif
@endsection

@section('isi')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($daftarKas as $k)
            <a href="{{ route('kas.index', ['kas' => $k->id]) }}"
               class="kartu p-3 transition hover:border-rapi-300 {{ request()->integer('kas') === $k->id ? 'border-rapi-400 bg-rapi-50' : '' }}">
                <div class="truncate text-xs uppercase tracking-wide text-slate-500">{{ $k->nama }}</div>
                <div class="angka mt-0.5 text-lg font-semibold {{ ($saldo[$k->akun_id] ?? 0) < 0 ? 'text-red-700' : '' }}">
                    Rp {{ rupiah($saldo[$k->akun_id] ?? 0, 0) }}
                </div>
                @if ($k->no_rekening)
                    <div class="truncate text-xs text-slate-400">{{ $k->no_rekening }}</div>
                @endif
            </a>
        @endforeach
    </div>

    <x-penyaring :aksi="route('kas.index')">
        <div>
            <label class="label" for="cari">Cari</label>
            <input id="cari" name="cari" class="kolom" placeholder="Nomor atau keterangan" value="{{ request('cari') }}">
        </div>
        <div>
            <label class="label" for="jenis">Jenis</label>
            <select id="jenis" name="jenis" class="kolom">
                <option value="">Semua</option>
                <option value="masuk" @selected(request('jenis') === 'masuk')>Uang masuk</option>
                <option value="keluar" @selected(request('jenis') === 'keluar')>Uang keluar</option>
                <option value="transfer" @selected(request('jenis') === 'transfer')>Transfer</option>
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
        @if (request('kas'))
            <input type="hidden" name="kas" value="{{ request('kas') }}">
        @endif
    </x-penyaring>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Nomor</th>
                    <th>Keterangan</th>
                    <th>Tempat uang</th>
                    <th>Status</th>
                    <th class="text-right">Masuk</th>
                    <th class="text-right">Keluar</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($transaksi as $t)
                    <tr class="cursor-pointer" onclick="location='{{ route('kas.show', $t) }}'">
                        <td class="whitespace-nowrap">{{ tanggal($t->tanggal, true) }}</td>
                        <td class="whitespace-nowrap font-medium">{{ $t->nomor }}</td>
                        <td>
                            {{ $t->keterangan }}
                            <span class="block text-xs text-slate-500">
                                @if ($t->jenis === 'transfer')
                                    ke {{ $t->akunKasTujuan?->nama }}
                                @else
                                    {{ $t->akunLawan?->nama }}
                                @endif
                                @if ($t->kontak) &middot; {{ $t->kontak->nama }} @endif
                            </span>
                        </td>
                        <td class="whitespace-nowrap">{{ $t->akunKas?->nama }}</td>
                        <td><x-status :nilai="$t->status" /></td>
                        <td class="kolom-uang text-kas-700">
                            {{ $t->jenis === 'masuk' ? rupiah($t->jumlah) : '' }}
                        </td>
                        <td class="kolom-uang text-red-700">
                            {{ in_array($t->jenis, ['keluar', 'transfer'], true) ? rupiah($t->jumlah) : '' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <x-kosong pesan="Belum ada transaksi kas."
                                      petunjuk="Mulai dengan mencatat setoran modal atau penerimaan pertama." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="tanpa-cetak mt-4">{{ $transaksi->links() }}</div>

@endsection
