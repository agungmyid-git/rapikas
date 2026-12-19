<?php

namespace App\Tenancy;

use App\Models\Usaha;
use App\Tenancy\Exceptions\UsahaTidakDipilih;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Penentu basis data mana yang sedang dipakai.
 *
 * Tiap UMKM punya basis datanya sendiri. Koneksi "tenant" di config/database.php
 * sengaja dibiarkan tanpa nama basis data; kelas inilah yang mengisinya setiap
 * permintaan masuk, lalu memutus dan menyambung ulang koneksinya supaya PDO
 * benar-benar berpindah — mengubah konfigurasi saja tidak cukup, sebab koneksi
 * yang sudah terlanjur terbuka akan tetap menunjuk basis data lama.
 *
 * Kelas ini didaftarkan sebagai singleton. Di bawah Octane atau saat antrean
 * bekerja, satu proses melayani banyak permintaan berturut-turut, jadi keadaan
 * di sini wajib dibersihkan setiap kali selesai — lihat lepas().
 */
class PengelolaUsaha
{
    private ?Usaha $usaha = null;

    /** Menunjuk koneksi "tenant" ke basis data sebuah usaha. */
    public function pakai(Usaha $usaha): void
    {
        if (blank($usaha->basis_data)) {
            throw new \RuntimeException(
                "Usaha {$usaha->nama} belum punya basis data. Jalankan php artisan rapikas:siapkan-usaha {$usaha->slug}."
            );
        }

        // Kalau usaha yang sama sudah aktif, jangan sentuh koneksinya —
        // memutus koneksi di tengah transaksi akan membatalkan transaksinya.
        if ($this->usaha?->id === $usaha->id) {
            return;
        }

        Config::set('database.connections.tenant.database', $usaha->basis_data);

        if (filled($usaha->db_host)) {
            Config::set('database.connections.tenant.host', $usaha->db_host);
            Config::set('database.connections.tenant.port', $usaha->db_port ?: 3306);
        }

        DB::purge('tenant');
        DB::reconnect('tenant');

        /*
         * Berkas lampiran ikut dipisahkan seperti basis datanya: akarnya
         * diarahkan ke direktori milik usaha ini. Dengan begitu tidak ada jalan
         * membaca berkas usaha lain, bahkan lewat kekeliruan program — sama
         * seperti tabel pembukuan yang memang tidak pernah bertemu.
         */
        Config::set('filesystems.disks.lampiran.root', $this->akarLampiran($usaha));

        // Disk yang sudah pernah dipakai disimpan Laravel apa adanya; mengubah
        // konfigurasinya saja tidak menggeser akarnya. Persis seperti koneksi
        // basis data yang harus diputus lebih dahulu.
        Storage::forgetDisk('lampiran');

        $this->usaha = $usaha;
    }

    /** Direktori berkas lampiran sebuah usaha. */
    public function akarLampiran(Usaha $usaha): string
    {
        return storage_path('app/lampiran/'.$usaha->basis_data);
    }

    /** Melepas usaha yang sedang aktif. Wajib dipanggil di akhir pekerjaan antrean. */
    public function lepas(): void
    {
        if ($this->usaha === null) {
            return;
        }

        DB::purge('tenant');
        Config::set('database.connections.tenant.database', null);

        // Akar lampiran dikembalikan ke induknya. Membiarkannya menunjuk
        // direktori usaha terakhir berarti permintaan berikutnya bisa membaca
        // berkas usaha sebelumnya — persoalan yang sama persis dengan koneksi
        // basis data yang lupa dilepas.
        Config::set('filesystems.disks.lampiran.root', storage_path('app/lampiran'));
        Storage::forgetDisk('lampiran');
        Config::set('database.connections.tenant.host', config('database.connections.pusat.host'));
        Config::set('database.connections.tenant.port', config('database.connections.pusat.port'));

        $this->usaha = null;
    }

    public function aktif(): ?Usaha
    {
        return $this->usaha;
    }

    public function adaYangAktif(): bool
    {
        return $this->usaha !== null;
    }

    /**
     * Usaha yang sedang dibuka, atau berhenti dengan galat.
     *
     * Dipakai oleh model pembukuan: kalau sebuah kueri pembukuan berjalan
     * tanpa usaha aktif, itu bukan keadaan yang boleh dibiarkan lewat diam-diam
     * — bisa jadi kuerinya menulis ke basis data usaha sebelumnya.
     */
    public function wajib(): Usaha
    {
        return $this->usaha ?? throw new UsahaTidakDipilih;
    }

    /**
     * Menjalankan sesuatu di dalam basis data usaha lain, lalu kembali.
     *
     * Dipakai perintah artisan yang menyapu semua usaha, misalnya migrasi dan
     * penyusutan bulanan. Usaha yang tadinya aktif dipulihkan meski terjadi
     * galat, supaya kegagalan pada satu usaha tidak menyeret usaha berikutnya
     * menulis ke basis data yang keliru.
     */
    public function sementara(Usaha $usaha, \Closure $kerja): mixed
    {
        $sebelumnya = $this->usaha;

        try {
            $this->pakai($usaha);

            return $kerja($usaha);
        } finally {
            $this->lepas();

            if ($sebelumnya) {
                $this->pakai($sebelumnya);
            }
        }
    }
}
