<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pengelompokan barang, dipakai laporan penjualan per kategori. */
class KategoriBarang extends ModelUsaha
{
    protected $table = 'kategori_barang';

    public function barang(): HasMany
    {
        return $this->hasMany(Barang::class, 'kategori_id');
    }
}
