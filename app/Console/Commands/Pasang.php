<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Menyiapkan portal dari nol: basis data pusat dan satu akun pengelola.
 *
 * Tidak menyentuh basis data usaha mana pun — itu tugas rapikas:daftar-usaha.
 */
class Pasang extends Command
{
    protected $signature = 'rapikas:pasang
                            {--nama= : Nama pengelola portal}
                            {--email= : Surel pengelola portal}
                            {--sandi= : Kata sandi pengelola portal}';

    protected $description = 'Menyiapkan basis data pusat dan akun pengelola portal';

    public function handle(): int
    {
        $nama = config('database.connections.pusat.database');

        $this->info("Menyiapkan basis data pusat: {$nama}");

        // Basis data pusat pun belum tentu ada saat pemasangan pertama, jadi
        // ia dibuat lewat koneksi tanpa memilih basis data.
        try {
            DB::connection('pusat')->getPdo();
        } catch (\Throwable) {
            $this->line('  Basis data belum ada, membuatnya lebih dahulu.');
            $this->buatBasisDataPusat($nama);
        }

        Artisan::call('migrate', [
            '--database' => 'pusat',
            '--path' => 'database/migrations/pusat',
            '--force' => true,
        ], $this->output);

        if (User::where('super_admin', true)->exists()) {
            $this->info('Akun pengelola sudah ada. Pemasangan selesai.');

            return self::SUCCESS;
        }

        // Tiga pilihan lengkap berarti pemasangan tanpa tanya-jawab: dipakai
        // oleh skrip pemasangan dan oleh alur baku di server, yang tidak punya
        // terminal untuk menjawab.
        $tanpaTanya = $this->option('nama') && $this->option('email') && $this->option('sandi');

        if (! $tanpaTanya) {
            if (! $this->input->isInteractive()) {
                $this->warn('Akun pengelola belum dibuat. Jalankan lagi dengan --nama, --email, dan --sandi.');

                return self::SUCCESS;
            }

            if (! confirm('Buat akun pengelola portal sekarang?', true)) {
                $this->warn('Dilewati. Portal belum bisa dipakai sampai ada akun pengelola.');

                return self::SUCCESS;
            }
        }

        $user = User::create([
            'nama' => $this->option('nama') ?: text('Nama lengkap', required: true),
            'email' => $this->option('email') ?: text('Alamat surel', required: true, validate: fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Alamat surel tidak sah.'),
            'password' => $this->option('sandi') ?: password('Kata sandi', required: true, validate: fn ($v) => strlen($v) >= 8 ? null : 'Kata sandi sekurang-kurangnya 8 huruf.'),
        ]);

        $user->sahkan()->forceFill(['super_admin' => true])->save();

        $this->info("Akun pengelola dibuat: {$user->email}");
        $this->line('Selanjutnya: php artisan rapikas:daftar-usaha');

        return self::SUCCESS;
    }

    private function buatBasisDataPusat(string $nama): void
    {
        if (! preg_match('/^[a-z0-9_]{3,64}$/', $nama)) {
            $this->error("Nama basis data pusat tidak sah: {$nama}");
            exit(self::FAILURE);
        }

        $config = config('database.connections.pusat');
        $config['database'] = null;
        config(['database.connections.pusat_sementara' => $config]);

        DB::connection('pusat_sementara')->statement(
            "CREATE DATABASE IF NOT EXISTS `{$nama}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );

        DB::purge('pusat');
    }
}
