<?php

namespace App\Console\Commands;

use App\Models\Usaha;
use App\Tenancy\PenyediaUsaha;
use Illuminate\Console\Command;

/**
 * Menyiapkan ulang pembukuan sebuah usaha yang sudah terdaftar tetapi basis
 * datanya belum jadi — biasanya karena pendaftaran gagal di tengah jalan.
 *
 * Aman diulang: migrasi hanya menjalankan berkas yang belum pernah dijalankan.
 */
class SiapkanUsaha extends Command
{
    protected $signature = 'rapikas:siapkan-usaha {slug} {--contoh : Sertakan data contoh}';

    protected $description = 'Membuat basis data dan isi awal pembukuan sebuah usaha';

    public function handle(PenyediaUsaha $penyedia): int
    {
        $usaha = Usaha::where('slug', $this->argument('slug'))->first();

        if (! $usaha) {
            $this->error('Usaha tidak ditemukan: '.$this->argument('slug'));

            return self::FAILURE;
        }

        if ($usaha->siap()) {
            $this->warn("{$usaha->nama} sudah disiapkan pada ".tanggal($usaha->disiapkan_at).'.');
            $this->line('Untuk sekadar memutakhirkan skemanya: php artisan rapikas:migrasi-usaha '.$usaha->slug);

            return self::SUCCESS;
        }

        $this->info("Menyiapkan {$usaha->nama} ({$usaha->basis_data})...");
        $penyedia->sediakan($usaha, denganContoh: (bool) $this->option('contoh'));
        $this->info('Selesai.');

        return self::SUCCESS;
    }
}
