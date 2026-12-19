<?php

namespace App\Console\Commands;

use App\Models\Usaha;
use App\Tenancy\PengelolaUsaha;
use App\Tenancy\PenyediaUsaha;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Menjalankan migrasi ke basis data seluruh usaha.
 *
 * Inilah harga yang dibayar karena tiap UMKM punya basis data sendiri: satu
 * berkas migrasi baru harus dijalankan sebanyak jumlah usaha yang terdaftar.
 * Karena itu perintah ini melaporkan tiap usaha satu per satu, dan sebuah
 * kegagalan tidak menghentikan usaha berikutnya — kalau berhenti di tengah,
 * sebagian usaha akan berjalan dengan skema lama tanpa ada yang tahu yang mana.
 *
 * Jalankan sebelum menaikkan versi baru ke produksi, bukan sesudahnya.
 */
class MigrasiUsaha extends Command
{
    protected $signature = 'rapikas:migrasi-usaha
                            {slug? : Hanya usaha tertentu}
                            {--periksa : Hanya menampilkan yang tertinggal, tanpa menjalankan}';

    protected $description = 'Menjalankan migrasi pembukuan ke seluruh usaha terdaftar';

    public function handle(PengelolaUsaha $pengelola, PenyediaUsaha $penyedia): int
    {
        $daftar = Usaha::query()
            ->whereNotNull('disiapkan_at')
            ->when($this->argument('slug'), fn ($q, $slug) => $q->where('slug', $slug))
            ->orderBy('nama')
            ->get();

        if ($daftar->isEmpty()) {
            $this->warn('Belum ada usaha yang siap dimigrasi.');

            return self::SUCCESS;
        }

        $gagal = [];
        $berubah = 0;

        foreach ($daftar as $usaha) {
            $this->line("• {$usaha->nama} ({$usaha->basis_data})");

            try {
                $keluaran = $pengelola->sementara($usaha, function () use ($penyedia) {
                    return $this->option('periksa')
                        ? $this->tertinggal()
                        : $penyedia->migrasi();
                });

                $ringkas = trim(preg_replace('/\s+/', ' ', $keluaran));

                if ($ringkas === '' || str_contains($ringkas, 'Nothing to migrate')) {
                    $this->line('  <fg=gray>sudah mutakhir</>');
                } else {
                    $berubah++;
                    foreach (array_filter(array_map('trim', explode("\n", $keluaran))) as $baris) {
                        $this->line('  '.$baris);
                    }
                }
            } catch (\Throwable $e) {
                // Sengaja tidak melempar ulang: usaha berikutnya harus tetap
                // dimigrasi supaya kegagalan tidak menyebar.
                $gagal[] = $usaha->nama;
                $this->error('  gagal: '.$e->getMessage());
            }
        }

        $this->newLine();
        $this->info("Selesai. {$daftar->count()} usaha diperiksa, {$berubah} berubah.");

        if ($gagal !== []) {
            $this->error('Gagal pada: '.implode(', ', $gagal));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function tertinggal(): string
    {
        Artisan::call('migrate:status', [
            '--database' => 'tenant',
            '--path' => 'database/migrations/tenant',
        ]);

        $baris = array_filter(
            explode("\n", Artisan::output()),
            fn ($b) => str_contains($b, 'Pending'),
        );

        return implode("\n", $baris);
    }
}
