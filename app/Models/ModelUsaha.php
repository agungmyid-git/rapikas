<?php

namespace App\Models;

use App\Tenancy\PengelolaUsaha;
use Illuminate\Database\Eloquent\Model;

/**
 * Induk semua model pembukuan.
 *
 * Dua hal yang dikerjakannya, dan keduanya penting:
 *
 * 1. Menetapkan koneksi "tenant", supaya tidak ada model pembukuan yang
 *    tanpa sengaja menulis ke basis data pusat.
 *
 * 2. Menolak berjalan kalau belum ada usaha yang dibuka. Tanpa pemeriksaan
 *    ini, kueri yang lolos dari middleware akan diam-diam memakai basis data
 *    yang terakhir tersambung — pada server yang melayani banyak permintaan,
 *    itu berarti pembukuan usaha lain.
 *
 * Karena pemisahan datanya berupa basis data terpisah, tidak ada kolom
 * usaha_id di tabel mana pun. Yang menjaga batas adalah koneksi, bukan WHERE.
 */
abstract class ModelUsaha extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    public function getConnectionName(): string
    {
        app(PengelolaUsaha::class)->wajib();

        return 'tenant';
    }

    /** Usaha yang pembukuannya sedang dibuka. */
    public function usaha(): Usaha
    {
        return app(PengelolaUsaha::class)->wajib();
    }
}
