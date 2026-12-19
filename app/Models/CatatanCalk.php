<?php

namespace App\Models;

/**
 * Satu catatan naratif pada Catatan atas Laporan Keuangan.
 *
 * Baris yang punya "kunci" mengganti salah satu bagian baku yang teks
 * bawaannya ada di CalkService. Baris tanpa kunci adalah catatan tambahan
 * yang ditulis sendiri oleh pemilik usaha.
 */
class CatatanCalk extends ModelUsaha
{
    protected $table = 'catatan_calk';

    /** Catatan tambahan, yang bukan pengganti bagian baku. */
    public function scopeTambahan($q)
    {
        return $q->whereNull('kunci')->orderBy('urutan')->orderBy('id');
    }
}
