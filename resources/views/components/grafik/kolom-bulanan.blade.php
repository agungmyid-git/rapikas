@props(['data' => []])

{{--
    Kolom berpasangan: penjualan dan beban per bulan, satu sumbu rupiah.
    SVG digambar di server — tanpa pustaka grafik, tanpa CDN. Warna lolos
    pemeriksaan buta warna (biru merek + oranye); oranye di bawah 3:1 terhadap
    latar putih, jadi angkanya juga tersedia di tabel di bawah grafik.
--}}

@php
    $W = 520; $H = 230; $kiri = 58; $kanan = 8; $atas = 14; $bawah = 30;
    $lebarPlot = $W - $kiri - $kanan;
    $tinggiPlot = $H - $atas - $bawah;

    $maks = max(1, ...array_map(fn ($b) => max($b['penjualan'], $b['beban']), $data ?: [['penjualan' => 0, 'beban' => 0]]));
    $langkah = \App\Support\Grafik::langkahRapi($maks / 4);
    $atap = $langkah * max(1, (int) ceil($maks / $langkah));
    $y = fn ($v) => $atas + $tinggiPlot - max(0, $v) / $atap * $tinggiPlot;

    $n = max(1, count($data));
    $pita = $lebarPlot / $n;
    $tebal = min(24, $pita * 0.28);
    $warna = ['penjualan' => '#1e62bd', 'beban' => '#f47230'];

    $kolom = function (float $x, float $nilai, float $tebal) use ($y, $atas, $tinggiPlot) {
        $dasar = $atas + $tinggiPlot;
        $puncak = $y($nilai);
        $t = $dasar - $puncak;
        if ($t <= 0.5) return '';
        $r = min(4, $t, $tebal / 2);
        return sprintf('M%.1f %.1f V%.1f Q%.1f %.1f %.1f %.1f H%.1f Q%.1f %.1f %.1f %.1f V%.1f Z',
            $x, $dasar, $puncak + $r, $x, $puncak, $x + $r, $puncak,
            $x + $tebal - $r, $x + $tebal, $puncak, $x + $tebal, $puncak + $r, $dasar);
    };
@endphp

<div class="relative" x-data="{ aktif: null }">
    <div class="mb-2 flex flex-wrap items-center gap-4 text-xs text-slate-600">
        <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $warna['penjualan'] }}"></span>Penjualan</span>
        <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $warna['beban'] }}"></span>Beban (termasuk harga pokok)</span>
    </div>

    <svg viewBox="0 0 {{ $W }} {{ $H }}" class="block h-auto w-full" role="img"
         aria-label="Penjualan dan beban enam bulan terakhir">
        {{-- Garis bantu dan angka sumbu --}}
        @for ($v = 0; $v <= $atap + 0.01; $v += $langkah)
            <line x1="{{ $kiri }}" x2="{{ $W - $kanan }}" y1="{{ $y($v) }}" y2="{{ $y($v) }}"
                  stroke="{{ $v == 0 ? '#cbd5e1' : '#eef2f6' }}" stroke-width="1" />
            <text class="grafik-teks" x="{{ $kiri - 8 }}" y="{{ $y($v) + 4 }}" text-anchor="end" font-size="12" fill="#64748b"
                  style="font-variant-numeric: tabular-nums">{{ \App\Support\Grafik::ringkas($v) }}</text>
        @endfor

        @foreach ($data as $i => $b)
            @php
                $tengah = $kiri + $pita * ($i + 0.5);
                $x1 = $tengah - $tebal - 1;
                $x2 = $tengah + 1;
            @endphp
            <g @mouseenter="aktif = {{ $i }}" @mouseleave="aktif = null" @focus="aktif = {{ $i }}" @blur="aktif = null"
               tabindex="0" class="outline-none">
                <rect x="{{ $kiri + $pita * $i }}" y="{{ $atas }}" width="{{ $pita }}" height="{{ $tinggiPlot }}"
                      :fill="aktif === {{ $i }} ? '#f1f5f9' : 'transparent'" />
                <path d="{{ $kolom($x1, $b['penjualan'], $tebal) }}" fill="{{ $warna['penjualan'] }}" />
                <path d="{{ $kolom($x2, $b['beban'], $tebal) }}" fill="{{ $warna['beban'] }}" />
                <text class="grafik-teks" x="{{ $tengah }}" y="{{ $H - 10 }}" text-anchor="middle" font-size="12" fill="#64748b">{{ $b['label'] }}</text>
                <title>{{ $b['judul'] }}: penjualan Rp {{ rupiah($b['penjualan'], 0) }}, beban Rp {{ rupiah($b['beban'], 0) }}, laba Rp {{ rupiah($b['laba'], 0) }}</title>
            </g>
        @endforeach
    </svg>

    {{-- Keterangan saat disorot --}}
    @foreach ($data as $i => $b)
        <div x-show="aktif === {{ $i }}" x-cloak
             class="pointer-events-none absolute top-6 z-10 w-56 rounded-lg border border-slate-200 bg-white p-3 text-xs shadow-lg"
             style="left: clamp(0px, calc({{ round(($kiri + $pita * ($i + 0.5)) / $W * 100, 2) }}% - 7rem), calc(100% - 14rem))">
            <div class="mb-1.5 font-medium text-slate-800">{{ $b['judul'] }}</div>
            <div class="flex justify-between gap-3"><span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm" style="background: {{ $warna['penjualan'] }}"></span>Penjualan</span><span class="angka">Rp {{ rupiah($b['penjualan'], 0) }}</span></div>
            <div class="flex justify-between gap-3"><span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm" style="background: {{ $warna['beban'] }}"></span>Beban</span><span class="angka">Rp {{ rupiah($b['beban'], 0) }}</span></div>
            <div class="mt-1 flex justify-between gap-3 border-t border-slate-100 pt-1 font-medium">
                <span>Laba bersih</span>
                <span class="angka {{ $b['laba'] < 0 ? 'text-red-700' : '' }}">Rp {{ rupiah($b['laba'], 0) }}</span>
            </div>
        </div>
    @endforeach

    <details class="mt-2 text-xs">
        <summary class="cursor-pointer text-slate-500 hover:text-slate-700">Lihat dalam tabel</summary>
        <table class="tabel mt-2">
            <thead><tr><th>Bulan</th><th class="text-right">Penjualan</th><th class="text-right">Beban</th><th class="text-right">Laba bersih</th></tr></thead>
            <tbody>
                @foreach ($data as $b)
                    <tr>
                        <td>{{ $b['judul'] }}</td>
                        <td class="kolom-uang">{{ rupiah($b['penjualan'], 0) }}</td>
                        <td class="kolom-uang">{{ rupiah($b['beban'], 0) }}</td>
                        <td class="kolom-uang {{ $b['laba'] < 0 ? 'text-red-700' : '' }}">{{ rupiah($b['laba'], 0) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </details>
</div>
