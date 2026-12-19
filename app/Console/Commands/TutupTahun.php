<?php

namespace App\Console\Commands;

use App\Models\TahunBuku;
use App\Models\Usaha;
use App\Services\TutupBukuService;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;

/**
 * Menutup tahun buku sebuah usaha.
 *
 * Sengaja hanya lewat baris perintah, bukan lewat tombol di web. Penutupan
 * tahun memindahkan seluruh saldo pendapatan dan beban ke Saldo Laba; ia bukan
 * tindakan yang layak berjarak satu klik dari layar biasa, dan orang yang
 * menjalankannya sebaiknya memang bermaksud demikian.
 */
class TutupTahun extends Command
{
    protected $signature = 'rapikas:tutup-tahun {slug : Slug usaha} {--tahun= : Tahun buku, bawaan yang aktif} {--paksa}';

    protected $description = 'Menutup tahun buku dan membentuk jurnal penutup';

    public function handle(PengelolaUsaha $pengelola, TutupBukuService $tutupBuku): int
    {
        $usaha = Usaha::where('slug', $this->argument('slug'))->first();

        if (! $usaha) {
            $this->error('Usaha tidak ditemukan: '.$this->argument('slug'));

            return self::FAILURE;
        }

        return $pengelola->sementara($usaha, function () use ($usaha, $tutupBuku) {
            $tahun = $this->option('tahun')
                ? TahunBuku::where('nama', $this->option('tahun'))->first()
                : TahunBuku::aktif();

            if (! $tahun) {
                $this->error('Tahun buku tidak ditemukan.');

                return self::FAILURE;
            }

            $this->line("Usaha      : {$usaha->nama}");
            $this->line("Tahun buku : {$tahun->nama}");
            $this->newLine();
            $this->warn('Penutupan memindahkan saldo pendapatan dan beban ke Saldo Laba.');
            $this->warn('Sesudahnya, laporan laba rugi tahun ini tidak lagi bisa diubah.');
            $this->newLine();

            if (! $this->option('paksa') && $this->input->isInteractive()
                && ! confirm("Tutup tahun buku {$tahun->nama} sekarang?", false)) {
                $this->line('Dibatalkan.');

                return self::SUCCESS;
            }

            try {
                $tutupBuku->tutupTahun($tahun);
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $this->info("Tahun buku {$tahun->nama} ditutup. Jurnal penutup sudah dibentuk.");
            $this->line('Buka tahun berikutnya lewat menu Tutup Periode bila belum ada.');

            return self::SUCCESS;
        });
    }
}
