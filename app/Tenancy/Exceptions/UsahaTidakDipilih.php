<?php

namespace App\Tenancy\Exceptions;

use RuntimeException;

/**
 * Dilempar saat pembukuan diakses tanpa ada usaha yang dipilih.
 *
 * Ini bukan galat pemakai, melainkan galat program: ada kode yang menyentuh
 * tabel pembukuan di luar konteks sebuah usaha. Dibiarkan meledak dengan
 * sengaja — diam-diam memakai basis data terakhir jauh lebih berbahaya.
 */
class UsahaTidakDipilih extends RuntimeException
{
    public function __construct(string $pesan = 'Belum ada usaha yang dipilih. Buka salah satu usaha terlebih dahulu.')
    {
        parent::__construct($pesan);
    }
}
