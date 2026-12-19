<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NPWP usaha (basis data pusat) disimpan terenkripsi (APP_KEY).
 * Pasangan migrasi tenant 2026_12_19_000001_enkripsi_rekening_dan_npwp.
 *
 * Isi basis data yang bocor — lewat cadangan, salinan, atau akses server —
 * tidak lagi memperlihatkan nomor rekening pemilik usaha dan NPWP pelanggan
 * atau pemasoknya. Model membukanya sendiri lewat cast 'encrypted'.
 *
 * Kolomnya dilebarkan ke TEXT karena teks terenkripsi jauh lebih panjang dari
 * nomor aslinya. Nilai lama dienkripsi di tempat; nilai yang sudah terenkripsi
 * dilewati, sehingga migrasi ini aman dijalankan ulang.
 *
 * KONSEKUENSI: APP_KEY hilang = kolom ini tak terbaca (data lain tetap utuh).
 */
return new class extends Migration
{
    private const KOLOM = [
        'usaha' => 'npwp',
    ];

    public function up(): void
    {
        foreach (self::KOLOM as $tabel => $kolom) {
            Schema::table($tabel, fn (Blueprint $t) => $t->text($kolom)->nullable()->change());

            DB::table($tabel)->whereNotNull($kolom)->where($kolom, '!=', '')->orderBy('id')
                ->each(function ($baris) use ($tabel, $kolom) {
                    if ($this->sudahTerenkripsi($baris->$kolom)) {
                        return;
                    }
                    DB::table($tabel)->where('id', $baris->id)
                        ->update([$kolom => Crypt::encryptString($baris->$kolom)]);
                });
        }
    }

    public function down(): void
    {
        foreach (self::KOLOM as $tabel => $kolom) {
            DB::table($tabel)->whereNotNull($kolom)->orderBy('id')
                ->each(function ($baris) use ($tabel, $kolom) {
                    if ($this->sudahTerenkripsi($baris->$kolom)) {
                        DB::table($tabel)->where('id', $baris->id)
                            ->update([$kolom => Crypt::decryptString($baris->$kolom)]);
                    }
                });

            $panjang = 25;
            Schema::table($tabel, fn (Blueprint $t) => $t->string($kolom, $panjang)->nullable()->change());
        }
    }

    private function sudahTerenkripsi(?string $nilai): bool
    {
        if ($nilai === null || $nilai === '') {
            return false;
        }
        try {
            Crypt::decryptString($nilai);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
