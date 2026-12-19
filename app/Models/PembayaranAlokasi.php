<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bagian sebuah pembayaran yang ditujukan ke satu faktur tertentu. */
class PembayaranAlokasi extends ModelUsaha
{
    protected $table = 'pembayaran_alokasi';

    protected function casts(): array
    {
        return ['jumlah' => 'decimal:2'];
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }

    public function penjualan(): BelongsTo
    {
        return $this->belongsTo(Penjualan::class);
    }

    public function pembelian(): BelongsTo
    {
        return $this->belongsTo(Pembelian::class);
    }
}
