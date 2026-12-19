<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris barang yang diretur, beserta rujukan ke baris faktur asalnya. */
class ReturPembelianBaris extends ModelUsaha
{
    protected $table = 'retur_pembelian_baris';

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
        return $this->belongsTo(ReturPembelian::class, 'retur_pembelian_id');
    }

    public function barisAsal(): BelongsTo
    {
        return $this->belongsTo(PembelianBaris::class, 'pembelian_baris_id');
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
