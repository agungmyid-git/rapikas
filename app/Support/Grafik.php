<?php

namespace App\Support;

/** Pembantu kecil untuk grafik SVG di dasbor: langkah sumbu dan angka ringkas. */
class Grafik
{
    /** Langkah sumbu yang enak dibaca: 1, 2, 2,5, atau 5 kali pangkat sepuluh. */
    public static function langkahRapi(float $kasar): float
    {
        if ($kasar <= 0) {
            return 1;
        }

        $pangkat = 10 ** floor(log10($kasar));
        foreach ([1, 2, 2.5, 5, 10] as $k) {
            if ($kasar <= $k * $pangkat) {
                return $k * $pangkat;
            }
        }

        return 10 * $pangkat;
    }

    /** Rupiah ringkas untuk sumbu: 0, 500 rb, 1,5 jt, 2 M. */
    public static function ringkas(float $n): string
    {
        $tanda = $n < 0 ? '−' : '';
        $n = abs($n);

        [$bagi, $akhiran] = match (true) {
            $n >= 1e12 => [1e12, ' T'],
            $n >= 1e9 => [1e9, ' M'],
            $n >= 1e6 => [1e6, ' jt'],
            $n >= 1e3 => [1e3, ' rb'],
            default => [1, ''],
        };

        $angka = rtrim(rtrim(number_format($n / $bagi, 1, ',', '.'), '0'), ',');

        return $tanda.$angka.$akhiran;
    }
}
