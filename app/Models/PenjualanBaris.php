<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris pada faktur penjualan. */
class PenjualanBaris extends ModelUsaha
{
    protected $table = 'penjualan_baris';

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'harga' => 'decimal:2',
            'diskon_persen' => 'decimal:2',
            'diskon_nilai' => 'decimal:2',
            'jumlah' => 'decimal:2',
            'hpp_satuan' => 'decimal:4',
            'hpp_total' => 'decimal:2',
        ];
    }

    public function penjualan(): BelongsTo
    {
        return $this->belongsTo(Penjualan::class);
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class);
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }
}
