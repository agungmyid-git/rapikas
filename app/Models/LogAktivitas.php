<?php

namespace App\Models;

/** Jejak perubahan pada pembukuan sebuah usaha. */
class LogAktivitas extends ModelUsaha
{
    protected $table = 'log_aktivitas';

    protected function casts(): array
    {
        return [
            'sebelum' => 'array',
            'sesudah' => 'array',
        ];
    }
}
