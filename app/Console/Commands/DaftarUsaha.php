<?php

namespace App\Console\Commands;

use App\Models\LogPusat;
use App\Models\Usaha;
use App\Models\User;
use App\Tenancy\PenyediaUsaha;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Mendaftarkan satu UMKM: membuat basis datanya, mengisi bagan akun, dan
 * menautkan pemiliknya.
 *
 * Dipakai untuk pendaftaran dari baris perintah dan sebagai jalan darurat bila
 * pendaftaran lewat web gagal di tengah jalan — perintah ini aman diulang.
 */
class DaftarUsaha extends Command
{
    protected $signature = 'rapikas:daftar-usaha
                            {--nama= : Nama usaha}
                            {--pemilik= : Surel pemilik yang sudah punya akun}
                            {--contoh : Isi dengan data contoh untuk mencoba}';

    protected $description = 'Mendaftarkan UMKM baru beserta basis data pembukuannya';

    public function handle(PenyediaUsaha $penyedia): int
    {
        $nama = $this->option('nama') ?: text('Nama usaha', placeholder: 'Warung Buah Segar', required: true);
        $slug = $this->slugUnik($nama);
        $basisData = $penyedia->namaBasisData($slug);

        if (Usaha::where('slug', $slug)->exists()) {
            $this->error("Usaha dengan nama itu sudah terdaftar (slug: {$slug}).");

            return self::FAILURE;
        }

        if ($penyedia->basisDataAda($basisData)) {
            $this->error("Basis data {$basisData} sudah ada, tetapi tidak ada usaha yang memilikinya.");
            $this->line('Hapus basis data itu lebih dahulu, atau pakai nama usaha yang lain.');

            return self::FAILURE;
        }

        $pemilik = $this->pemilik();

        $jenis = $this->option('nama')
            ? 'dagang'
            : select('Jenis usaha', Usaha::JENIS, default: 'dagang');

        $this->line('');
        $this->line("  Nama usaha  : {$nama}");
        $this->line("  Basis data  : {$basisData}");
        $this->line("  Pemilik     : {$pemilik->nama} <{$pemilik->email}>");
        $this->line('');

        if (! $this->option('nama') && ! confirm('Lanjutkan?', true)) {
            return self::SUCCESS;
        }

        $usaha = DB::connection('pusat')->transaction(function () use ($nama, $slug, $basisData, $jenis, $pemilik) {
            $usaha = Usaha::create([
                'nama' => $nama,
                'slug' => $slug,
                'nama_pemilik' => $pemilik->nama,
                'jenis_usaha' => $jenis,
                'basis_data' => $basisData,
                'status' => Usaha::AKTIF,
                'didaftarkan_oleh' => $pemilik->id,
            ]);

            $usaha->pengguna()->attach($pemilik->id, ['peran' => 'pemilik', 'aktif' => true]);

            LogPusat::create([
                'usaha_id' => $usaha->id,
                'user_id' => $pemilik->id,
                'aksi' => 'usaha_didaftarkan',
                'keterangan' => "Usaha {$nama} didaftarkan lewat baris perintah",
                'data' => ['basis_data' => $basisData],
            ]);

            return $usaha->refresh();
        });

        $this->info("Membuat basis data {$basisData} dan menjalankan migrasi...");

        try {
            $penyedia->sediakan($usaha, denganContoh: (bool) $this->option('contoh'));
        } catch (\Throwable $e) {
            // Pendaftaran yang gagal di tengah meninggalkan baris usaha tanpa
            // pembukuan. Dibiarkan ada dengan sengaja: menghapusnya otomatis
            // berarti membuang jejak kegagalan yang justru perlu diperiksa.
            // Perintah ini aman dijalankan lagi setelah sebabnya dibereskan.
            $this->error('Penyiapan gagal: '.$e->getMessage());
            $this->line("Baris usaha tetap disimpan. Setelah diperbaiki, jalankan: php artisan rapikas:siapkan-usaha {$slug}");

            return self::FAILURE;
        }

        $this->info("Selesai. {$nama} siap dipakai.");
        $this->line("Masuk sebagai {$pemilik->email}, lalu pilih usaha ini.");

        return self::SUCCESS;
    }

    /** Akun pemilik: yang sudah ada, atau dibuatkan sekarang. */
    private function pemilik(): User
    {
        if ($surel = $this->option('pemilik')) {
            $user = User::where('email', $surel)->first();

            if (! $user) {
                $this->error("Tidak ada akun dengan surel {$surel}.");
                exit(self::FAILURE);
            }

            return $user;
        }

        $surel = text('Surel pemilik', required: true);
        $user = User::where('email', $surel)->first();

        if ($user) {
            $this->line("  Memakai akun yang sudah ada: {$user->nama}");

            return $user;
        }

        return User::create([
            'nama' => text('Nama pemilik', required: true),
            'email' => $surel,
            'password' => password('Kata sandi', required: true, validate: fn ($v) => strlen($v) >= 8 ? null : 'Kata sandi sekurang-kurangnya 8 huruf.'),
        ])->sahkan();
    }

    private function slugUnik(string $nama): string
    {
        $dasar = Str::slug($nama);
        $slug = $dasar;
        $n = 2;

        while (Usaha::where('slug', $slug)->exists()) {
            $slug = $dasar.'-'.$n++;
        }

        return $slug;
    }
}
