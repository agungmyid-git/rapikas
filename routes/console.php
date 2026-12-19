<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Salinan data ke Google Drive pemilik usaha. Harian; perintahnya sendiri yang
// memilih usaha yang jatuh tempo (mingguan/bulanan).
\Illuminate\Support\Facades\Schedule::command('rapikas:salinan-drive')
    ->dailyAt('02:15')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

// Pemasangan mandiri: cadangan harian ke /app/backup-offsite (dipetakan ke
// folder di komputer pemasang). Layanan resmi mencadangkan lewat timer server
// yang juga mengenkripsi dan mengirimnya keluar, sehingga ini mati di sana.
if (config('rapikas.cadangan_harian')) {
    \Illuminate\Support\Facades\Schedule::command('rapikas:cadangkan --tujuan=/app/backup-offsite --simpan=30')
        ->dailyAt('23:30')
        ->timezone('Asia/Jakarta')
        ->withoutOverlapping()
        ->onOneServer();
}
