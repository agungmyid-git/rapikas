@extends('layouts.app')
@section('judul', 'Buku Besar')
@section('subjudul', $data ? $data['akun']->label() : 'Pilih akun')

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('laporan.buku-besar')">
        <div class="min-w-64">
            <label class="label" for="akun">Akun</label>
            <select id="akun" name="akun" class="kolom">
                @foreach ($daftarAkun as $a)
                    <option value="{{ $a->id }}" @selected($akunId == $a->id)>{{ $a->kode }} — {{ $a->nama }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="dari">Dari tanggal</label>
            <input id="dari" type="date" name="dari" value="{{ $dari }}" class="kolom">
        </div>
        <div>
            <label class="label" for="sampai">Sampai tanggal</label>
            <input id="sampai" type="date" name="sampai" value="{{ $sampai }}" class="kolom">
        </div>
    </x-penyaring>

    @if (! $data)
        <x-kosong pesan="Belum ada akun yang bisa ditampilkan." />
    @else
        <x-kepala-laporan :judul="'BUKU BESAR — '.$data['akun']->nama"
                          :periode="tanggal($dari).' sampai '.tanggal($sampai)" />

        <div class="kartu overflow-x-auto">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Nomor</th>
                        <th>Keterangan</th>
                        <th class="text-right">Debit</th>
                        <th class="text-right">Kredit</th>
                        <th class="text-right">Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="bg-slate-50 font-medium">
                        <td colspan="5" class="px-3 py-1.5">Saldo awal per {{ tanggal($dari) }}</td>
                        <td class="kolom-uang">{{ akuntansi($data['saldo_awal']) }}</td>
                    </tr>

                    @forelse ($data['baris'] as $b)
                        <tr>
                            <td class="whitespace-nowrap">{{ tanggal($b->tanggal, true) }}</td>
                            <td class="whitespace-nowrap">
                                <a href="{{ route('jurnal.show', $b->jurnal_id) }}" class="font-medium text-rapi-700 hover:underline">
                                    {{ $b->nomor }}
                                </a>
                            </td>
                            <td>
                                {{ $b->keterangan ?: $b->jurnal_keterangan }}
                                @if ($b->kontak)
                                    <span class="block text-xs text-slate-500">{{ $b->kontak }}</span>
                                @endif
                            </td>
                            <td class="kolom-uang">{{ (float) $b->debit != 0.0 ? rupiah($b->debit) : '' }}</td>
                            <td class="kolom-uang">{{ (float) $b->kredit != 0.0 ? rupiah($b->kredit) : '' }}</td>
                            <td class="kolom-uang font-medium">{{ akuntansi($b->saldo) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-kosong pesan="Tidak ada mutasi pada rentang ini." /></td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-slate-300 font-semibold">
                        <td colspan="3" class="px-3 py-2">Saldo akhir per {{ tanggal($sampai) }}</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah($data['baris']->sum('debit')) }}</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah($data['baris']->sum('kredit')) }}</td>
                        <td class="kolom-uang px-3 py-2">{{ akuntansi($data['saldo_akhir']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif

@endsection
