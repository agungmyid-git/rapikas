<?php

namespace Tests;

use App\Models\Pengaturan;
use App\Models\Usaha;
use App\Models\User;
use App\Tenancy\PengelolaUsaha;
use App\Tenancy\PenyediaUsaha;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Induk seluruh tes.
 *
 * Skema basis data pusat dan basis data usaha dibangun sekali per proses, lalu
 * isinya dikosongkan dan ditanam ulang di tiap tes. Membangun ulang skema tiap
 * tes akan menghabiskan berpuluh detik untuk hasil yang sama.
 *
 * Yang sengaja tidak dilakukan: memakai transaksi yang dibatalkan di akhir tes.
 * Sebagian besar service RapiKas membuka transaksinya sendiri, dan transaksi
 * bersarang di MySQL tidak benar-benar bersarang — pembatalan di luar akan
 * membatalkan yang di dalam tanpa ketahuan, sehingga tes bisa lulus atas
 * keadaan yang sebenarnya tidak pernah tersimpan.
 */
abstract class TestCase extends BaseTestCase
{
    protected Usaha $usaha;

    protected User $pengguna;

    private static bool $skemaSiap = false;

    /**
     * Pegangan kunci proses.
     *
     * Disimpan sebagai properti statis supaya hidup selama proses berjalan —
     * pegangan berkas yang dilepas pemulung memori akan melepas kuncinya juga.
     */
    private static $kunci = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanSkema();
        $this->kosongkanPusat();

        $this->pengguna = User::create([
            'nama' => 'Pemilik Uji',
            'email' => 'uji@rapikas.test',
            'password' => 'rahasia-uji',
        ])->sahkan();

        $this->usaha = Usaha::create([
            'nama' => 'Toko Uji',
            'slug' => 'toko-uji',
            'nama_pemilik' => 'Pemilik Uji',
            'jenis_usaha' => 'dagang',
            'bentuk_badan' => 'orang_pribadi',
            'basis_data' => app(PenyediaUsaha::class)->namaBasisData('toko-uji'),
            'status' => Usaha::AKTIF,
            'disiapkan_at' => now(),
        ]);

        $this->usaha->pengguna()->attach($this->pengguna->id, ['peran' => 'pemilik', 'aktif' => true]);

        // Dibaca ulang supaya nilai bawaan basis data ikut terbawa, persis
        // seperti yang terjadi pada permintaan web yang sesungguhnya.
        $this->usaha->refresh();

        app(PengelolaUsaha::class)->pakai($this->usaha);

        $this->kosongkanUsaha();
        $this->tanamUsaha();
    }

    protected function tearDown(): void
    {
        app(PengelolaUsaha::class)->lepas();

        parent::tearDown();
    }

    /**
     * Membuka kembali basis data usaha sesudah sebuah permintaan HTTP.
     *
     * Middleware TetapkanUsaha melepas koneksinya di akhir tiap permintaan —
     * memang harus begitu, supaya permintaan berikutnya tidak mewarisi basis
     * data usaha sebelumnya. Akibatnya, tes yang memeriksa isi basis data
     * sesudah memanggil get() atau post() harus membukanya kembali lebih dulu.
     */
    protected function bukaLagi(): static
    {
        app(PengelolaUsaha::class)->pakai($this->usaha);

        return $this;
    }

    /**
     * Mengubah profil usaha yang sedang terbuka.
     *
     * Perlu jalur tersendiri karena PengelolaUsaha memegang satu contoh model;
     * memanggil update() saja akan meninggalkan contoh itu membawa nilai lama,
     * dan service membaca profil usaha lewat contoh itu.
     */
    protected function aturUsaha(array $isi): void
    {
        $this->usaha->update($isi);
        $this->usaha->refresh();

        app(PengelolaUsaha::class)->lepas();
        app(PengelolaUsaha::class)->pakai($this->usaha);
    }

    /** Masuk sebagai pengguna uji dengan usaha uji sudah terbuka. */
    protected function sebagai(string $peran = 'pemilik'): static
    {
        $this->usaha->pengguna()->updateExistingPivot($this->pengguna->id, ['peran' => $peran]);

        $this->actingAs($this->pengguna)
            ->withSession(['usaha_id' => $this->usaha->id, 'usaha_peran' => $peran]);

        return $this;
    }

    // ---------------------------------------------------------------- privat

    private function siapkanSkema(): void
    {
        if (self::$skemaSiap) {
            return;
        }

        $this->kunciProses();

        $pusat = config('database.connections.pusat.database');
        $tenant = app(PenyediaUsaha::class)->namaBasisData('toko-uji');

        // Pemeriksaan pengaman: tes tidak boleh menyentuh basis data yang
        // dipakai sehari-hari. Salah satu env yang lupa diatur sudah cukup
        // untuk menghapus pembukuan sungguhan.
        foreach ([$pusat, $tenant] as $nama) {
            if (! str_contains($nama, 'uji')) {
                throw new \RuntimeException(
                    "Basis data uji \"{$nama}\" tidak memuat kata \"uji\". ".
                    'Periksa DB_DATABASE dan RAPIKAS_AWALAN_DB di phpunit.xml sebelum menjalankan tes.'
                );
            }
        }

        $tanpaBasis = config('database.connections.pusat');
        $tanpaBasis['database'] = null;
        config(['database.connections.uji_bootstrap' => $tanpaBasis]);

        foreach ([$pusat, $tenant] as $nama) {
            DB::connection('uji_bootstrap')->statement("DROP DATABASE IF EXISTS `{$nama}`");
            DB::connection('uji_bootstrap')->statement(
                "CREATE DATABASE `{$nama}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
            );
        }

        DB::purge('pusat');

        Artisan::call('migrate', [
            '--database' => 'pusat',
            '--path' => 'database/migrations/pusat',
            '--force' => true,
        ]);

        config(['database.connections.tenant.database' => $tenant]);
        DB::purge('tenant');

        Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => 'database/migrations/tenant',
            '--force' => true,
        ]);

        /*
         * Kedua koneksi disambung ulang sesudah migrasi.
         *
         * Migrasi yang mengubah tabel yang sudah ada — menambah kolom, misalnya
         * — membuat MySQL menolak kueri berikutnya pada koneksi yang masih
         * memegang definisi lamanya, dengan galat 1412 "Table definition has
         * changed". Gejalanya menyesatkan: tes gagal berpindah-pindah dan
         * seolah-olah tabelnya tidak pernah dikosongkan.
         */
        DB::purge('pusat');
        DB::purge('tenant');

        self::$skemaSiap = true;
    }

    /**
     * Memastikan hanya satu suite tes berjalan pada satu waktu.
     *
     * Nama basis data ujinya tetap, dan tiap proses membongkarnya lalu memasang
     * ulang di awal. Dua proses yang berjalan bersamaan — dua jendela terminal,
     * atau dua sesi yang bekerja pada repositori yang sama — akan saling
     * menghapus tabel di tengah jalan.
     *
     * Gejalanya menyesatkan sekali: tes gagal berpindah-pindah dengan "Table
     * doesn't exist" dan "Duplicate entry" bergantian, seolah ada kerusakan di
     * dalam kodenya sendiri. Lebih baik berhenti seketika dengan alasan yang
     * jelas daripada menghasilkan suite merah yang menyesatkan orang yang
     * membacanya.
     */
    private function kunciProses(): void
    {
        $berkas = storage_path('framework/uji.lock');

        if (! is_dir(dirname($berkas))) {
            mkdir(dirname($berkas), 0775, true);
        }

        self::$kunci = fopen($berkas, 'c');

        if (self::$kunci === false || ! flock(self::$kunci, LOCK_EX | LOCK_NB)) {
            throw new \RuntimeException(
                'Ada proses tes lain yang sedang berjalan pada repositori ini. '
                .'Basis data uji dipakai bersama dan akan saling dirusak — tunggu proses itu selesai, '
                .'lalu jalankan lagi.'
            );
        }
    }

    private function kosongkanPusat(): void
    {
        $this->kosongkan('pusat', ['migrations']);
    }

    private function kosongkanUsaha(): void
    {
        config(['database.connections.tenant.database' => app(PenyediaUsaha::class)->namaBasisData('toko-uji')]);

        $this->kosongkan('tenant', ['migrations']);
    }

    /** Mengosongkan seluruh tabel sebuah koneksi tanpa membongkar skemanya. */
    private function kosongkan(string $koneksi, array $kecuali = []): void
    {
        $db = DB::connection($koneksi);
        $nama = $db->getDatabaseName();

        $tabel = collect($db->select(
            'SELECT TABLE_NAME AS nama FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
            [$nama]
        ))->pluck('nama')->reject(fn ($t) => in_array($t, $kecuali, true));

        $db->statement('SET FOREIGN_KEY_CHECKS=0');

        foreach ($tabel as $t) {
            // DELETE, bukan TRUNCATE. TRUNCATE adalah pernyataan DDL: ia memicu
            // commit tersirat dan membuat MySQL menolak kueri berikutnya pada
            // koneksi yang masih memegang definisi tabel lama, dengan galat 1412
            // "Table definition has changed". Gejalanya menyesatkan — tes gagal
            // berpindah-pindah dan seolah-olah tabelnya tidak pernah dikosongkan.
            // DELETE hanyalah DML biasa dan bebas dari seluruh persoalan itu.
            $db->statement("DELETE FROM `{$t}`");
        }

        $db->statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function tanamUsaha(): void
    {
        Pengaturan::lupakan();

        (new TenantSeeder)->run();
    }
}
