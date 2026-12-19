<?php

namespace App\Console\Commands;

use App\Models\SalinanDrive as Sambungan;
use App\Models\Usaha;
use App\Services\GoogleDrive\KlienDrive;
use App\Services\GoogleDrive\SalinanDriveService;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Mengirim salinan data ke Google Drive pemilik untuk setiap usaha yang
 * tersambung dan sudah jatuh tempo. Dijadwalkan harian; perintah ini sendiri
 * yang menentukan usaha mana yang perlu dikirim (mingguan/bulanan).
 *
 * Kegagalan satu usaha tidak menghentikan usaha lain.
 */
class SalinanDrive extends Command
{
    protected $signature = 'rapikas:salinan-drive {--paksa : Kirim walau belum jatuh tempo}';

    protected $description = 'Mengirim salinan data pembukuan ke Google Drive pemilik usaha';

    public function handle(PengelolaUsaha $pengelola, SalinanDriveService $salinan): int
    {
        if (! KlienDrive::aktif()) {
            $this->line('Salinan Google Drive belum dikonfigurasi (GOOGLE_DRIVE_CLIENT_ID kosong).');

            return self::SUCCESS;
        }

        $gagal = 0;
        $daftar = Usaha::query()->whereNotNull('disiapkan_at')->where('status', Usaha::AKTIF)->orderBy('nama')->get();

        foreach ($daftar as $usaha) {
            try {
                $pengelola->sementara($usaha, function () use ($salinan, $usaha) {
                    if (! Schema::connection('tenant')->hasTable('salinan_drive')) {
                        return;
                    }
                    $sambungan = Sambungan::first();
                    if (! $sambungan || (! $this->option('paksa') && ! $sambungan->jatuhTempo())) {
                        return;
                    }
                    $salinan->kirim($sambungan);
                    $this->line("• {$usaha->nama}: terkirim");
                });
            } catch (Throwable $e) {
                $gagal++;
                $this->error("• {$usaha->nama}: GAGAL — {$e->getMessage()}");
                report($e);
            }
        }

        return $gagal ? self::FAILURE : self::SUCCESS;
    }
}
