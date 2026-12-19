<?php

use App\Models\Usaha;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Support\Carbon;

if (! function_exists('rupiah')) {
    /** 1234567.5 -> "1.234.567,50". Tanpa simbol, supaya rapi di kolom tabel. */
    function rupiah(float|int|string|null $nilai, int $desimal = 2): string
    {
        return number_format((float) $nilai, $desimal, ',', '.');
    }
}

if (! function_exists('rp')) {
    /** 1234567.5 -> "Rp 1.234.567,50" */
    function rp(float|int|string|null $nilai, int $desimal = 2): string
    {
        return 'Rp '.rupiah($nilai, $desimal);
    }
}

if (! function_exists('akuntansi')) {
    /** Nilai negatif ditulis dalam kurung, sebagaimana lazimnya laporan keuangan. */
    function akuntansi(float|int|string|null $nilai, int $desimal = 2): string
    {
        $nilai = (float) $nilai;

        return $nilai < 0 ? '('.rupiah(abs($nilai), $desimal).')' : rupiah($nilai, $desimal);
    }
}

if (! function_exists('qty')) {
    /**
     * Kuantitas tanpa nol di belakang koma: 2.0000 -> "2", 0.5000 -> "0,5".
     *
     * UMKM menjual dalam pecahan (setengah kilo, seperempat meter), tetapi
     * menulis "2,0000 pcs" di nota membuat pembacanya ragu.
     */
    function qty(float|int|string|null $nilai): string
    {
        $nilai = (float) $nilai;
        $teks = rtrim(rtrim(number_format($nilai, 4, ',', '.'), '0'), ',');

        return $teks === '' ? '0' : $teks;
    }
}

if (! function_exists('nama_bulan')) {
    function nama_bulan(int $bulan): string
    {
        return [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ][$bulan] ?? (string) $bulan;
    }
}

if (! function_exists('tanggal')) {
    /** 2026-08-30 -> "30 Agustus 2026", atau "30/08/2026" bila singkat. */
    function tanggal(Carbon|string|null $tanggal, bool $singkat = false): string
    {
        if (! $tanggal) {
            return '-';
        }

        $tanggal = $tanggal instanceof Carbon ? $tanggal : Carbon::parse($tanggal);

        return $singkat
            ? $tanggal->format('d/m/Y')
            : $tanggal->day.' '.nama_bulan($tanggal->month).' '.$tanggal->year;
    }
}

if (! function_exists('terbilang')) {
    /**
     * 1500 -> "seribu lima ratus".
     *
     * Kuitansi dan nota di Indonesia lazim mencantumkan jumlah dalam huruf
     * sebagai pengaman terhadap angka yang diubah setelah ditandatangani.
     * Pecahan sen diabaikan; rupiah tidak lagi beredar dalam pecahan itu.
     */
    function terbilang(float|int $nilai): string
    {
        $nilai = (int) floor(abs($nilai));

        $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        $ubah = function (int $n) use (&$ubah, $satuan): string {
            return match (true) {
                $n < 12 => $satuan[$n],
                $n < 20 => $ubah($n - 10).' belas',
                $n < 100 => $ubah(intdiv($n, 10)).' puluh'.($n % 10 ? ' '.$ubah($n % 10) : ''),
                $n < 200 => 'seratus'.($n - 100 ? ' '.$ubah($n - 100) : ''),
                $n < 1000 => $ubah(intdiv($n, 100)).' ratus'.($n % 100 ? ' '.$ubah($n % 100) : ''),
                $n < 2000 => 'seribu'.($n - 1000 ? ' '.$ubah($n - 1000) : ''),
                $n < 1_000_000 => $ubah(intdiv($n, 1000)).' ribu'.($n % 1000 ? ' '.$ubah($n % 1000) : ''),
                $n < 1_000_000_000 => $ubah(intdiv($n, 1_000_000)).' juta'.($n % 1_000_000 ? ' '.$ubah($n % 1_000_000) : ''),
                $n < 1_000_000_000_000 => $ubah(intdiv($n, 1_000_000_000)).' miliar'.($n % 1_000_000_000 ? ' '.$ubah($n % 1_000_000_000) : ''),
                default => $ubah(intdiv($n, 1_000_000_000_000)).' triliun'.($n % 1_000_000_000_000 ? ' '.$ubah($n % 1_000_000_000_000) : ''),
            };
        };

        return $nilai === 0 ? 'nol' : trim(preg_replace('/\s+/', ' ', $ubah($nilai)));
    }
}

if (! function_exists('usaha_aktif')) {
    /** Usaha yang pembukuannya sedang dibuka, atau null di luar konteks usaha. */
    function usaha_aktif(): ?Usaha
    {
        return app(PengelolaUsaha::class)->aktif();
    }
}

if (! function_exists('boleh')) {
    /**
     * Apakah peran pengguna pada usaha yang sedang dibuka termasuk salah satu
     * dari yang disebut. Dipakai di Blade untuk menyembunyikan tombol yang
     * ujungnya akan ditolak middleware.
     */
    function boleh(string ...$peran): bool
    {
        $sekarang = session('usaha_peran');

        return $sekarang === 'pemilik' || in_array($sekarang, $peran, true);
    }
}
