<?php

namespace App\Tenancy;

use App\Models\Usaha;
use Database\Seeders\ContohSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Membuat, memigrasi, dan membongkar basis data sebuah usaha.
 *
 * Ini satu-satunya tempat yang boleh menjalankan CREATE DATABASE dan DROP
 * DATABASE. Nama basis data dirakit dari slug usaha, bukan dari masukan
 * pemakai secara langsung — nama basis data tidak bisa dipasang sebagai
 * parameter terikat di MySQL, jadi satu-satunya pengaman yang tersisa adalah
 * memastikan namanya cuma huruf kecil, angka, dan garis bawah.
 */
class PenyediaUsaha
{
    public function __construct(private PengelolaUsaha $pengelola) {}

    /** "Warung Buah Segar" -> "rapikas_u_warung_buah_segar" */
    public function namaBasisData(string $slug): string
    {
        $bersih = Str::of($slug)->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();

        if ($bersih === '') {
            throw new \InvalidArgumentException('Nama usaha tidak menghasilkan nama basis data yang sah.');
        }

        $awalan = (string) config('rapikas.awalan_db');

        // MySQL membatasi nama basis data pada 64 karakter.
        return Str::limit($awalan.$bersih, 64, '');
    }

    /**
     * Menyiapkan pembukuan sebuah usaha dari nol: basis data, seluruh tabel,
     * bagan akun bawaan, dan tahun buku berjalan.
     *
     * Aman diulang. Kalau basis datanya sudah ada, migrasi hanya menjalankan
     * berkas yang belum pernah dijalankan.
     */
    public function sediakan(Usaha $usaha, bool $denganContoh = false): void
    {
        $this->buatBasisData($usaha->basis_data);

        $this->pengelola->sementara($usaha, function () use ($usaha, $denganContoh) {
            $this->migrasi();

            // Bagan akun hanya diisi kalau memang masih kosong. Penyediaan yang
            // gagal di tengah meninggalkan tabel yang sudah terisi sebagian;
            // mengisinya lagi akan berhenti pada akun pertama yang bentrok, dan
            // pesan galatnya menyembunyikan sebab kegagalan yang sesungguhnya.
            if (DB::connection('tenant')->table('akun')->doesntExist()) {
                Artisan::call('db:seed', [
                    '--class' => TenantSeeder::class,
                    '--database' => 'tenant',
                    '--force' => true,
                ]);
            }

            if ($denganContoh) {
                Artisan::call('db:seed', [
                    '--class' => ContohSeeder::class,
                    '--database' => 'tenant',
                    '--force' => true,
                ]);
            }

            $usaha->forceFill(['disiapkan_at' => now()])->save();
        });
    }

    /** Menjalankan migrasi tenant pada koneksi yang sedang aktif. */
    public function migrasi(): string
    {
        Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => 'database/migrations/tenant',
            '--realpath' => false,
            '--force' => true,
        ]);

        return Artisan::output();
    }

    /**
     * Membuang basis data sebuah usaha. Tidak bisa dibatalkan.
     *
     * Dipanggil hanya oleh perintah artisan yang meminta konfirmasi ketikan
     * nama usaha; tidak pernah dari permintaan web.
     */
    public function hapusBasisData(Usaha $usaha): void
    {
        $nama = $this->pastikanAman($usaha->basis_data);

        $this->pengelola->lepas();
        DB::connection('pusat')->statement("DROP DATABASE IF EXISTS `{$nama}`");
    }

    public function basisDataAda(string $nama): bool
    {
        return DB::connection('pusat')
            ->select('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$nama]) !== [];
    }

    private function buatBasisData(string $nama): void
    {
        $nama = $this->pastikanAman($nama);

        DB::connection('pusat')->statement(
            "CREATE DATABASE IF NOT EXISTS `{$nama}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
    }

    /**
     * Nama basis data disisipkan langsung ke dalam pernyataan SQL karena MySQL
     * tidak menerimanya sebagai parameter. Karena itu ia harus diperiksa di
     * sini, bukan dipercaya dari pemanggil.
     */
    private function pastikanAman(string $nama): string
    {
        if (! preg_match('/^[a-z0-9_]{3,64}$/', $nama)) {
            throw new \InvalidArgumentException("Nama basis data tidak sah: {$nama}");
        }

        return $nama;
    }
}
