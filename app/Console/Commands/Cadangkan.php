<?php

namespace App\Console\Commands;

use App\Models\Usaha;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;

/**
 * Mencadangkan basis data pusat, basis data seluruh usaha, dan berkas
 * lampirannya.
 *
 * Tiap usaha dicadangkan ke berkasnya sendiri. Itu memang lebih banyak berkas
 * daripada satu cadangan gabungan, tetapi memungkinkan satu UMKM dipulihkan
 * tanpa menyentuh pembukuan UMKM lain — dan pemulihan sebagian jauh lebih
 * sering dibutuhkan daripada pemulihan seluruhnya.
 *
 * Lampiran ikut disalin. Cadangan yang hanya memuat basis data akan memulihkan
 * baris yang menunjuk foto nota yang sudah tidak ada — pembukuannya utuh,
 * buktinya lenyap, dan itu baru ketahuan saat buktinya justru diperlukan.
 */
class Cadangkan extends Command
{
    protected $signature = 'rapikas:cadangkan
                            {--tujuan= : Direktori tujuan, bawaan storage/app/cadangan}
                            {--mysqldump= : Jalur mysqldump bila tidak ada di PATH}
                            {--simpan=14 : Hapus cadangan yang lebih tua dari sekian hari}';

    protected $description = 'Mencadangkan basis data pusat dan seluruh usaha';

    public function handle(): int
    {
        $tujuan = rtrim($this->option('tujuan') ?: storage_path('app/cadangan'), '/\\');
        $stempel = now()->format('Y-m-d_His');
        $dir = $tujuan.DIRECTORY_SEPARATOR.$stempel;

        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error("Tidak dapat membuat direktori {$dir}.");

            return self::FAILURE;
        }

        $mysqldump = $this->option('mysqldump') ?: 'mysqldump';
        $basis = config('database.connections.pusat');

        $daftar = collect([config('database.connections.pusat.database')])
            ->merge(Usaha::whereNotNull('disiapkan_at')->pluck('basis_data'))
            ->unique();

        $gagal = 0;

        foreach ($daftar as $nama) {
            $berkas = $dir.DIRECTORY_SEPARATOR.$nama.'.sql';

            $perintah = array_filter([
                $mysqldump,
                '--host='.$basis['host'],
                '--port='.$basis['port'],
                '--user='.$basis['username'],
                $basis['password'] !== '' ? '--password='.$basis['password'] : null,
                '--single-transaction',   // konsisten tanpa mengunci tabel
                '--routines',
                '--default-character-set=utf8mb4',
                '--result-file='.$berkas,
                $nama,
            ]);

            $hasil = Process::timeout(600)->run($perintah);

            if ($hasil->successful() && is_file($berkas)) {
                $this->line(sprintf('  <fg=green>ok</>  %-40s %s', $nama, $this->ukuran($berkas)));
            } else {
                $gagal++;
                $this->line("  <fg=red>GAGAL</> {$nama}");
                $this->line('        '.trim($hasil->errorOutput() ?: $hasil->output()));
            }
        }

        $gagal += $this->salinLampiran($dir);

        $this->newLine();
        $this->info("Cadangan tersimpan di {$dir}");

        $this->bersihkanYangLama($tujuan, (int) $this->option('simpan'));

        if ($gagal > 0) {
            $this->error("{$gagal} basis data gagal dicadangkan.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Menyalin berkas lampiran tiap usaha.
     *
     * @return int jumlah yang gagal
     */
    private function salinLampiran(string $dir): int
    {
        $sumber = storage_path('app/lampiran');

        if (! is_dir($sumber)) {
            return 0;
        }

        $tujuan = $dir.DIRECTORY_SEPARATOR.'lampiran';
        $berkas = 0;
        $besar = 0;

        $isi = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sumber, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($isi as $item) {
            $relatif = substr($item->getPathname(), strlen($sumber) + 1);
            $sasaran = $tujuan.DIRECTORY_SEPARATOR.$relatif;

            if ($item->isDir()) {
                if (! is_dir($sasaran)) {
                    mkdir($sasaran, 0775, true);
                }

                continue;
            }

            if (! is_dir(dirname($sasaran))) {
                mkdir(dirname($sasaran), 0775, true);
            }

            if (! copy($item->getPathname(), $sasaran)) {
                $this->line('  <fg=red>GAGAL</> menyalin lampiran '.$relatif);

                return 1;
            }

            $berkas++;
            $besar += $item->getSize();
        }

        if ($berkas > 0) {
            $this->line(sprintf(
                '  <fg=green>ok</>  %-40s %d berkas, %s',
                'lampiran',
                $berkas,
                $besar >= 1048576 ? round($besar / 1048576, 1).' MB' : round($besar / 1024).' KB',
            ));
        }

        return 0;
    }

    /**
     * Membuang cadangan lama.
     *
     * Cadangan yang menumpuk tanpa dibersihkan akan memenuhi cakram, dan cakram
     * yang penuh membuat basis datanya sendiri berhenti menulis — kegagalan yang
     * disebabkan justru oleh usaha mengamankan data.
     */
    private function bersihkanYangLama(string $tujuan, int $hari): void
    {
        if ($hari <= 0) {
            return;
        }

        $batas = now()->subDays($hari);
        $dibuang = 0;

        foreach (glob($tujuan.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (! preg_match('/\d{4}-\d{2}-\d{2}_\d{6}$/', $dir)) {
                continue;
            }

            if (Carbon::createFromTimestamp(filemtime($dir))->lt($batas)) {
                array_map('unlink', glob($dir.DIRECTORY_SEPARATOR.'*') ?: []);
                rmdir($dir);
                $dibuang++;
            }
        }

        if ($dibuang > 0) {
            $this->line("<fg=gray>{$dibuang} cadangan lebih tua dari {$hari} hari dibuang.</>");
        }
    }

    private function ukuran(string $berkas): string
    {
        $b = filesize($berkas) ?: 0;

        return match (true) {
            $b >= 1048576 => round($b / 1048576, 1).' MB',
            $b >= 1024 => round($b / 1024).' KB',
            default => $b.' B',
        };
    }
}
