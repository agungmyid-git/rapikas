@extends('layouts.app')
@section('judul', 'Jejak Aktivitas')
@section('subjudul', 'Siapa mengubah apa, dan kapan')

@section('isi')

    <x-penyaring :aksi="route('log.index')">
        <div>
            <label class="label" for="cari">Cari</label>
            <input id="cari" name="cari" class="kolom" placeholder="Keterangan atau nama pengguna" value="{{ request('cari') }}">
        </div>
        <div>
            <label class="label" for="aksi">Tindakan</label>
            <select id="aksi" name="aksi" class="kolom">
                <option value="">Semua</option>
                @foreach (['dibuat', 'diubah', 'diposting', 'dibatalkan', 'dihapus'] as $a)
                    <option value="{{ $a }}" @selected(request('aksi') === $a)>{{ ucfirst($a) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="dari">Sejak</label>
            <input id="dari" type="date" name="dari" class="kolom" value="{{ request('dari') }}">
        </div>
    </x-penyaring>

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th class="w-44">Waktu</th>
                    <th class="w-32">Tindakan</th>
                    <th>Keterangan</th>
                    <th class="w-40">Oleh</th>
                    <th class="w-32">Dari alamat</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $l)
                    <tr>
                        <td class="whitespace-nowrap text-slate-600">
                            {{ tanggal($l->created_at, true) }}
                            <span class="block text-xs">{{ $l->created_at->format('H:i') }}</span>
                        </td>
                        <td>
                            @php
                                $gaya = [
                                    'dibuat' => 'bg-slate-100 text-slate-700',
                                    'diubah' => 'bg-amber-100 text-amber-800',
                                    'diposting' => 'bg-rapi-100 text-rapi-800',
                                    'dibatalkan' => 'bg-red-100 text-red-700',
                                    'dihapus' => 'bg-red-100 text-red-700',
                                ][$l->aksi] ?? 'bg-slate-100 text-slate-700';
                            @endphp
                            <span class="lencana {{ $gaya }}">{{ $l->aksi }}</span>
                        </td>
                        <td>{{ $l->keterangan }}</td>
                        <td class="text-slate-600">{{ $l->user_nama ?? '—' }}</td>
                        <td class="angka text-xs text-slate-400">{{ $l->ip ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-kosong pesan="Belum ada aktivitas tercatat." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="tanpa-cetak mt-4">{{ $daftar->links() }}</div>

    <p class="mt-3 text-xs text-slate-500">
        Nama pengguna disalin ke tiap baris, bukan sekadar ditautkan. Dengan begitu jejaknya tetap terbaca
        bertahun-tahun kemudian meski akun orangnya sudah dihapus.
    </p>

@endsection
