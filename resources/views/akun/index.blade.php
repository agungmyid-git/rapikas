@extends('layouts.app')
@section('judul', 'Bagan Akun')
@section('subjudul', 'Daftar akun yang dipakai membukukan')

@section('aksi')
    @if (boleh('admin', 'akuntan'))
        <a href="{{ route('akun.create') }}" class="tombol-utama tanpa-cetak text-xs">
            <x-ikon nama="tambah" class="h-4 w-4" /> Tambah akun
        </a>
    @endif
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('akun.index')">
        <div>
            <label class="label" for="cari">Cari</label>
            <input id="cari" name="cari" class="kolom" placeholder="Kode atau nama akun" value="{{ request('cari') }}">
        </div>
        <div>
            <label class="label" for="kelompok">Kelompok</label>
            <select id="kelompok" name="kelompok" class="kolom">
                <option value="">Semua</option>
                @foreach (\App\Models\Akun::KELOMPOK as $kunci => $k)
                    <option value="{{ $kunci }}" @selected(request('kelompok') === $kunci)>{{ $k['nama'] }}</option>
                @endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 pb-2 text-sm">
            <input type="checkbox" name="nonaktif" value="1" @checked(request('nonaktif'))
                   class="rounded border-slate-300 text-rapi-700 focus:ring-rapi-600">
            Termasuk yang nonaktif
        </label>
    </x-penyaring>

    <x-kepala-laporan judul="BAGAN AKUN" />

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th class="w-24">Kode</th>
                    <th>Nama akun</th>
                    <th>Kelompok</th>
                    <th class="text-center">Saldo normal</th>
                    <th class="text-right">Saldo saat ini</th>
                    <th class="tanpa-cetak w-24"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($akun as $a)
                    <tr class="{{ $a->aktif ? '' : 'opacity-50' }} {{ $a->detail ? '' : 'bg-slate-50/70 font-semibold' }}">
                        <td class="whitespace-nowrap font-medium">{{ $a->kode }}</td>
                        <td style="padding-left: {{ 0.75 + ($a->level - 1) * 1.25 }}rem">
                            {{ $a->nama }}
                            @if ($a->kontra)
                                <span class="lencana ml-1 bg-slate-100 text-slate-600">kontra</span>
                            @endif
                            @if (! $a->aktif)
                                <span class="lencana ml-1 bg-slate-200 text-slate-600">nonaktif</span>
                            @endif
                            @if ($a->nama_awam)
                                <span class="block text-xs font-normal text-slate-400">{{ $a->nama_awam }}</span>
                            @endif
                        </td>
                        <td class="text-slate-600">{{ $a->namaKelompok() }}</td>
                        <td class="text-center">{{ $a->saldo_normal === 'D' ? 'Debit' : 'Kredit' }}</td>
                        <td class="kolom-uang">
                            @if ($a->detail)
                                <a href="{{ route('laporan.buku-besar', ['akun' => $a->id]) }}" class="hover:underline">
                                    {{ akuntansi($saldo[$a->id] ?? 0) }}
                                </a>
                            @endif
                        </td>
                        <td class="tanpa-cetak whitespace-nowrap text-right">
                            @if (boleh('admin', 'akuntan'))
                                <a href="{{ route('akun.edit', $a) }}" class="text-xs text-rapi-700 hover:underline">Ubah</a>
                                @unless ($a->sistem)
                                    <form method="POST" action="{{ route('akun.destroy', $a) }}" class="ml-2 inline"
                                          onsubmit="return confirm('Hapus atau nonaktifkan akun {{ $a->kode }}?')">
                                        @csrf @method('DELETE')
                                        <button class="text-xs text-red-700 hover:underline">Hapus</button>
                                    </form>
                                @endunless
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-kosong pesan="Tidak ada akun yang cocok." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="tanpa-cetak mt-3 text-xs text-slate-500">
        Baris berlatar abu-abu adalah akun induk — ia hanya menjumlahkan dan tidak bisa menerima transaksi.
        Akun bawaan yang ditunjuk modul lain tidak bisa dihapus, tetapi boleh dinonaktifkan.
    </p>

@endsection
