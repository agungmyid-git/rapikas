@extends('layouts.app')
@section('judul', 'Tempat Uang')
@section('subjudul', 'Laci kasir, rekening bank, dan dompet digital')

@section('aksi')
    @if (boleh('admin'))
        <a href="{{ route('akun-kas.create') }}" class="tombol-utama tanpa-cetak text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Tambah
        </a>
    @endif
@endsection

@section('isi')

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Jenis</th>
                    <th>Rekening</th>
                    <th>Akun buku besar</th>
                    <th class="text-right">Saldo</th>
                    <th class="tanpa-cetak w-24"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $k)
                    <tr class="{{ $k->aktif ? '' : 'opacity-50' }}">
                        <td>
                            <span class="font-medium">{{ $k->nama }}</span>
                            @if ($k->utama)
                                <span class="lencana ml-1 bg-rapi-100 text-rapi-800">utama</span>
                            @endif
                            @if (! $k->aktif)
                                <span class="lencana ml-1 bg-slate-200 text-slate-600">nonaktif</span>
                            @endif
                        </td>
                        <td>{{ \App\Models\AkunKas::JENIS[$k->jenis] ?? $k->jenis }}</td>
                        <td>
                            @if ($k->no_rekening)
                                <span class="angka">{{ $k->no_rekening }}</span>
                                <span class="block text-xs text-slate-500">{{ $k->bank }}{{ $k->atas_nama ? ' · a.n. '.$k->atas_nama : '' }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-slate-600">{{ $k->akun?->kode }} — {{ $k->akun?->nama }}</td>
                        <td class="kolom-uang font-medium {{ ($saldo[$k->akun_id] ?? 0) < 0 ? 'text-red-700' : '' }}">
                            {{ rupiah($saldo[$k->akun_id] ?? 0) }}
                        </td>
                        <td class="tanpa-cetak whitespace-nowrap text-right">
                            @if (boleh('admin'))
                                <a href="{{ route('akun-kas.edit', $k) }}" class="text-xs text-rapi-700 hover:underline">Ubah</a>
                                <form method="POST" action="{{ route('akun-kas.destroy', $k) }}" class="ml-2 inline"
                                      onsubmit="return confirm('Hapus atau nonaktifkan {{ $k->nama }}?')">
                                    @csrf @method('DELETE')
                                    <button class="text-xs text-red-700 hover:underline">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-kosong pesan="Belum ada tempat uang." /></td></tr>
                @endforelse
            </tbody>
            @if ($daftar->isNotEmpty())
                <tfoot>
                    <tr class="border-t-2 border-slate-300 font-semibold">
                        <td colspan="4" class="px-3 py-2">JUMLAH UANG YANG ADA</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah(array_sum($saldo)) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    <p class="mt-3 text-xs text-slate-500">
        Saldo tidak disimpan di tabel ini — ia selalu dihitung ulang dari buku besar akun yang ditunjuk,
        sehingga tidak mungkin ada dua angka saldo yang berbeda untuk kas yang sama.
    </p>

@endsection
