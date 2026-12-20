@props(['data' => []])

{{--
    Saldo seluruh tempat uang di akhir tiap hari. Satu seri, jadi tanpa legenda:
    judul kartunya sudah menyebut apa yang digambar. Garis 2px, sapuan 10%,
    titik akhir bercincin putih dengan angka saldo terakhir.
--}}

@php
    $W = 360; $H = 210; $kiri = 40; $kanan = 46; $atas = 14; $bawah = 26;
    $lebarPlot = $W - $kiri - $kanan;
    $tinggiPlot = $H - $atas - $bawah;

    $nilai = array_column($data, 'saldo') ?: [0];
    $maks = max(0, ...$nilai);
    $min = min(0, ...$nilai);
    $langkah = \App\Support\Grafik::langkahRapi(max(1, $maks - $min) / 4);
    $atap = $langkah * (int) ceil($maks / $langkah);
    $lantai = $langkah * (int) floor($min / $langkah);
    if ($atap == $lantai) $atap = $lantai + $langkah;

    $n = max(2, count($data));
    $x = fn ($i) => $kiri + $i / ($n - 1) * $lebarPlot;
    $y = fn ($v) => $atas + ($atap - $v) / ($atap - $lantai) * $tinggiPlot;

    $titik = collect($data)->map(fn ($d, $i) => sprintf('%.1f,%.1f', $x($i), $y($d['saldo'])))->implode(' ');
    $nol = $y(0);
    $sapuan = $data ? sprintf('M%.1f,%.1f L%s L%.1f,%.1f Z', $x(0), $nol, str_replace(' ', ' L', $titik), $x(count($data) - 1), $nol) : '';
    $akhir = $data ? end($data) : null;
    $warna = '#1e62bd';
    $titikJson = collect($data)->map(fn ($d, $i) => ['x' => round($x($i) / $W * 100, 3), 'y' => round($y($d['saldo']), 1), 'label' => $d['label'], 'saldo' => 'Rp '.rupiah($d['saldo'], 0)])->values();
@endphp

<div class="relative" x-data="{ aktif: null, titik: @js($titikJson),
        sorot(e) { const r = e.currentTarget.getBoundingClientRect();
                   const px = (e.clientX - r.left) / r.width * 100;
                   let terdekat = 0;
                   this.titik.forEach((t, i) => { if (Math.abs(t.x - px) < Math.abs(this.titik[terdekat].x - px)) terdekat = i; });
                   this.aktif = terdekat; } }">
    <svg viewBox="0 0 {{ $W }} {{ $H }}" class="block h-auto w-full" role="img"
         aria-label="Saldo uang 30 hari terakhir" @mousemove="sorot($event)" @mouseleave="aktif = null">
        @for ($v = $lantai; $v <= $atap + 0.01; $v += $langkah)
            <line x1="{{ $kiri }}" x2="{{ $W - $kanan }}" y1="{{ $y($v) }}" y2="{{ $y($v) }}"
                  stroke="{{ abs($v) < 0.01 ? '#cbd5e1' : '#eef2f6' }}" stroke-width="1" />
            <text x="{{ $kiri - 8 }}" y="{{ $y($v) + 4 }}" text-anchor="end" font-size="11" fill="#64748b"
                  style="font-variant-numeric: tabular-nums">{{ \App\Support\Grafik::ringkas($v) }}</text>
        @endfor

        @if ($data)
            <path d="{{ $sapuan }}" fill="{{ $warna }}" fill-opacity="0.1" />
            <polyline points="{{ $titik }}" fill="none" stroke="{{ $warna }}" stroke-width="2"
                      stroke-linejoin="round" stroke-linecap="round" />

            {{-- Label tanggal: awal, tengah, akhir --}}
            @foreach ([0, intdiv(count($data) - 1, 2), count($data) - 1] as $i)
                <text x="{{ $x($i) }}" y="{{ $H - 8 }}" font-size="11" fill="#64748b"
                      text-anchor="{{ $i === 0 ? 'start' : ($i === count($data) - 1 ? 'end' : 'middle') }}">{{ $data[$i]['label'] }}</text>
            @endforeach

            {{-- Garis bidik saat disorot --}}
            <g x-show="aktif !== null" x-cloak>
                <line :x1="titik[aktif ?? 0].x / 100 * {{ $W }}" :x2="titik[aktif ?? 0].x / 100 * {{ $W }}"
                      y1="{{ $atas }}" y2="{{ $atas + $tinggiPlot }}" stroke="#94a3b8" stroke-width="1" />
                <circle :cx="titik[aktif ?? 0].x / 100 * {{ $W }}" :cy="titik[aktif ?? 0].y" r="4"
                        fill="{{ $warna }}" stroke="#fff" stroke-width="2" />
            </g>

            <circle cx="{{ $x(count($data) - 1) }}" cy="{{ $y($akhir['saldo']) }}" r="4" fill="{{ $warna }}" stroke="#fff" stroke-width="2" />
            <text x="{{ $x(count($data) - 1) + 8 }}" y="{{ $y($akhir['saldo']) + 4 }}" font-size="11" font-weight="600" fill="#1e293b"
                  style="font-variant-numeric: tabular-nums">{{ \App\Support\Grafik::ringkas($akhir['saldo']) }}</text>
        @endif
    </svg>

    <div x-show="aktif !== null" x-cloak
         class="pointer-events-none absolute top-2 z-10 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg"
         :style="aktif !== null ? `left: clamp(0px, calc(${titik[aktif].x}% - 4.5rem), calc(100% - 9rem))` : ''">
        <div class="text-slate-500" x-text="aktif !== null ? titik[aktif].label : ''"></div>
        <div class="angka font-medium text-slate-800" x-text="aktif !== null ? titik[aktif].saldo : ''"></div>
    </div>

    <details class="mt-2 text-xs">
        <summary class="cursor-pointer text-slate-500 hover:text-slate-700">Lihat dalam tabel</summary>
        <div class="mt-2 max-h-64 overflow-y-auto">
            <table class="tabel">
                <thead><tr><th>Tanggal</th><th class="text-right">Saldo akhir hari</th></tr></thead>
                <tbody>
                    @foreach (array_reverse($data) as $d)
                        <tr><td>{{ tanggal($d['tanggal']) }}</td><td class="kolom-uang">{{ rupiah($d['saldo'], 0) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</div>
