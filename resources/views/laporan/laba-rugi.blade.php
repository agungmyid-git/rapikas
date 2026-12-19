@extends('layouts.app')
@section('judul', 'Laporan Laba Rugi')
@section('subjudul', tanggal($dari).' sampai '.tanggal($sampai))

@section('aksi')
    <button onclick="window.print()" class="tombol-biasa tanpa-cetak text-xs">
        <x-ikon nama="cetak" class="h-4 w-4" /> Cetak
    </button>
@endsection

@section('isi')

    <x-penyaring :aksi="route('laporan.laba-rugi')">
        <div>
            <label class="label" for="dari">Dari tanggal</label>
            <input id="dari" type="date" name="dari" value="{{ $dari }}" class="kolom">
        </div>
        <div>
            <label class="label" for="sampai">Sampai tanggal</label>
            <input id="sampai" type="date" name="sampai" value="{{ $sampai }}" class="kolom">
        </div>
    </x-penyaring>

    <x-kepala-laporan judul="LAPORAN LABA RUGI"
                      :periode="'Periode '.tanggal($dari).' sampai '.tanggal($sampai)" />

    @php
        /*
         * Penyanding dengan periode sebelumnya yang sama panjang. Angka laba
         * tunggal sukar dinilai; yang memberi arti adalah perubahannya.
         */
        $beda = function (float $kini, float $lalu): ?string {
            if ($lalu == 0.0) {
                return null;
            }
            $persen = round(($kini - $lalu) / abs($lalu) * 100);

            return ($persen >= 0 ? '+' : '').$persen.'%';
        };
    @endphp

    <div class="kartu overflow-hidden">
        <table class="tabel">
            <thead>
                <tr>
                    <th>Keterangan</th>
                    <th class="text-right">Periode ini</th>
                    <th class="text-right print:hidden">Periode sebelumnya</th>
                    <th class="text-right print:hidden">Beda</th>
                </tr>
            </thead>
            <tbody>

                {{-- ------------------------------------------------ Pendapatan --}}
                <tr><td colspan="4" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Pendapatan</td></tr>
                @foreach ($data['pendapatan'] as $b)
                    <tr>
                        <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                        <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                        <td class="kolom-uang text-slate-400 print:hidden">—</td>
                        <td class="print:hidden"></td>
                    </tr>
                @endforeach
                <tr class="font-semibold">
                    <td class="px-3 py-1.5">Penjualan Bersih</td>
                    <td class="kolom-uang">{{ akuntansi($data['penjualan_bersih']) }}</td>
                    <td class="kolom-uang text-slate-500 print:hidden">{{ akuntansi($banding['penjualan_bersih']) }}</td>
                    <td class="kolom-uang text-xs text-slate-500 print:hidden">
                        {{ $beda($data['penjualan_bersih'], $banding['penjualan_bersih']) ?? '' }}
                    </td>
                </tr>

                {{-- ----------------------------------------------- Beban pokok --}}
                <tr><td colspan="4" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Beban Pokok Penjualan</td></tr>
                @forelse ($data['beban_pokok'] as $b)
                    <tr>
                        <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                        <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                        <td class="print:hidden"></td>
                        <td class="print:hidden"></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-1.5 pl-6 text-slate-400">Tidak ada.</td></tr>
                @endforelse

                <tr class="border-t-2 border-slate-300 font-semibold">
                    <td class="px-3 py-1.5">LABA KOTOR</td>
                    <td class="kolom-uang {{ $data['laba_kotor'] < 0 ? 'text-red-700' : '' }}">{{ akuntansi($data['laba_kotor']) }}</td>
                    <td class="kolom-uang text-slate-500 print:hidden">{{ akuntansi($banding['laba_kotor']) }}</td>
                    <td class="kolom-uang text-xs text-slate-500 print:hidden">{{ $beda($data['laba_kotor'], $banding['laba_kotor']) ?? '' }}</td>
                </tr>
                @if ($data['margin_kotor'] !== null)
                    <tr class="print:hidden">
                        <td class="px-3 pb-2 text-xs text-slate-500" colspan="4">
                            Margin kotor {{ $data['margin_kotor'] }}% dari penjualan
                            @if ($banding['margin_kotor'] !== null)
                                &middot; periode sebelumnya {{ $banding['margin_kotor'] }}%
                            @endif
                        </td>
                    </tr>
                @endif

                {{-- ---------------------------------------- Beban operasional --}}
                <tr><td colspan="4" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Beban Operasional</td></tr>
                @forelse ($data['beban'] as $b)
                    <tr>
                        <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                        <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                        <td class="print:hidden"></td>
                        <td class="print:hidden"></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-3 py-1.5 pl-6 text-slate-400">Tidak ada.</td></tr>
                @endforelse
                <tr class="font-medium">
                    <td class="px-3 py-1.5">Jumlah Beban Operasional</td>
                    <td class="kolom-uang">{{ akuntansi($data['total_beban']) }}</td>
                    <td class="kolom-uang text-slate-500 print:hidden">{{ akuntansi($banding['total_beban']) }}</td>
                    <td class="kolom-uang text-xs text-slate-500 print:hidden">{{ $beda($data['total_beban'], $banding['total_beban']) ?? '' }}</td>
                </tr>

                <tr class="border-t border-slate-300 font-semibold">
                    <td class="px-3 py-1.5">LABA USAHA</td>
                    <td class="kolom-uang {{ $data['laba_usaha'] < 0 ? 'text-red-700' : '' }}">{{ akuntansi($data['laba_usaha']) }}</td>
                    <td class="kolom-uang text-slate-500 print:hidden">{{ akuntansi($banding['laba_usaha']) }}</td>
                    <td class="print:hidden"></td>
                </tr>

                {{-- ------------------------------------- Pendapatan/beban lain --}}
                @if ($data['lain']->isNotEmpty())
                    <tr><td colspan="4" class="bg-slate-50/60 px-3 py-1.5 text-xs font-semibold uppercase text-slate-600">Pendapatan dan Beban di Luar Usaha</td></tr>
                    @foreach ($data['lain'] as $b)
                        <tr>
                            <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                            <td class="kolom-uang">
                                {{ akuntansi($b->akun->kelompok === 'beban_lain' ? -$b->saldo : $b->saldo) }}
                            </td>
                            <td class="print:hidden"></td>
                            <td class="print:hidden"></td>
                        </tr>
                    @endforeach
                @endif

                <tr class="border-t border-slate-300 font-semibold">
                    <td class="px-3 py-1.5">LABA SEBELUM PAJAK</td>
                    <td class="kolom-uang {{ $data['laba_sebelum_pajak'] < 0 ? 'text-red-700' : '' }}">
                        {{ akuntansi($data['laba_sebelum_pajak']) }}
                    </td>
                    <td class="kolom-uang text-slate-500 print:hidden">{{ akuntansi($banding['laba_sebelum_pajak']) }}</td>
                    <td class="print:hidden"></td>
                </tr>

                {{-- ----------------------------------------------------- Pajak --}}
                @foreach ($data['pajak'] as $b)
                    <tr>
                        <td class="px-3 py-1.5 pl-6">{{ $b->akun->nama }}</td>
                        <td class="kolom-uang">{{ akuntansi($b->saldo) }}</td>
                        <td class="print:hidden"></td>
                        <td class="print:hidden"></td>
                    </tr>
                @endforeach

                <tr class="border-t-2 border-slate-400 text-base font-bold">
                    <td class="px-3 py-2">LABA (RUGI) BERSIH</td>
                    <td class="kolom-uang {{ $data['laba_bersih'] < 0 ? 'text-red-700' : 'text-kas-700' }}">
                        {{ akuntansi($data['laba_bersih']) }}
                    </td>
                    <td class="kolom-uang text-sm text-slate-500 print:hidden">{{ akuntansi($banding['laba_bersih']) }}</td>
                    <td class="kolom-uang text-xs text-slate-500 print:hidden">{{ $beda($data['laba_bersih'], $banding['laba_bersih']) ?? '' }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @if ($data['total_pajak'] == 0.0 && $usahaAktif->skema_pajak === 'pph_final')
        <p class="tanpa-cetak mt-3 text-xs text-slate-500">
            Beban PPh Final belum tampak pada periode ini. Hitung dan bukukan lebih dahulu di
            <a href="{{ route('pajak.index') }}" class="text-rapi-700 underline">menu Pajak UMKM</a>
            supaya laba bersihnya mencerminkan pajak yang benar-benar terutang.
        </p>
    @endif

@endsection
