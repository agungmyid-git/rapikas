<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris barang yang diretur, beserta rujukan ke baris faktur asalnya. */
class ReturPenjualanBaris extends ModelUsaha
{
    protected $table = 'retur_penjualan_baris';

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'harga' => 'decimal:2',
            'jumlah' => 'decimal:2',
            'hpp_satuan' => 'decimal:4',
            'hpp_total' => 'decimal:2',
        ];
    }

    public function retur(): BelongsTo
    {
        return $this->belongsTo(ReturPenjualan::class, 'retur_penjualan_id');
    }

    public function barisAsal(): BelongsTo
    {
        return $this->belongsTo(PenjualanBaris::class, 'penjualan_baris_id');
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
