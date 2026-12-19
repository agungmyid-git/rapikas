@extends('layouts.app')
@section('judul', 'Neraca Saldo')
@section('subjudul', tanggal($dari).' sampai '.tanggal($sampai))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('laporan.neraca-saldo')">
        <div>
            <label class="label" for="dari">Dari tanggal</label>
            <input id="dari" type="date" name="dari" value="{{ $dari }}" class="kolom">
        </div>
        <div>
            <label class="label" for="sampai">Sampai tanggal</label>
            <input id="sampai" type="date" name="sampai" value="{{ $sampai }}" class="kolom">
        </div>
    </x-penyaring>

    <x-kepala-laporan judul="NERACA SALDO"
                      :periode="'Periode '.tanggal($dari).' sampai '.tanggal($sampai)" />

    <div class="kartu overflow-x-auto">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama akun</th>
                    <th class="text-right">Saldo awal</th>
                    <th class="text-right">Mutasi debit</th>
                    <th class="text-right">Mutasi kredit</th>
                    <th class="text-right">Saldo akhir</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($baris as $b)
                    <tr>
                        <td class="whitespace-nowrap font-medium">{{ $b->akun->kode }}</td>
                        <td>
                            <a href="{{ route('laporan.buku-besar', ['akun' => $b->akun->id, 'dari' => $dari, 'sampai' => $sampai]) }}"
                               class="hover:text-rapi-700 hover:underline">{{ $b->akun->nama }}</a>
                        </td>
                        <td class="kolom-uang text-slate-600">{{ akuntansi($b->saldo_awal) }}</td>
                        <td class="kolom-uang">{{ $b->debit != 0.0 ? rupiah($b->debit) : '—' }}</td>
                        <td class="kolom-uang">{{ $b->kredit != 0.0 ? rupiah($b->kredit) : '—' }}</td>
                        <td class="kolom-uang font-medium">{{ akuntansi($b->saldo_akhir) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-kosong pesan="Belum ada mutasi pada periode ini." /></td></tr>
                @endforelse
            </tbody>
            @if ($baris->isNotEmpty())
                <tfoot>
                    <tr class="border-t-2 border-slate-300 font-semibold">
                        <td colspan="3" class="px-3 py-2">JUMLAH MUTASI</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah($baris->sum('debit')) }}</td>
                        <td class="kolom-uang px-3 py-2">{{ rupiah($baris->sum('kredit')) }}</td>
                        <td class="px-3 py-2"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    @php $selisih = round($baris->sum('debit') - $baris->sum('kredit'), 2); @endphp
    @if ($selisih != 0.0)
        <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            Jumlah mutasi debit dan kredit berbeda sebesar Rp {{ rupiah(abs($selisih)) }}.
            Pada pembukuan yang sehat keduanya selalu sama persis.
        </div>
    @endif

@endsection
