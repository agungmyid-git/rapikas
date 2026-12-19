<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris pada tagihan pembelian. */
class PembelianBaris extends ModelUsaha
{
    protected $table = 'pembelian_baris';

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

    public function pembelian(): BelongsTo
    {
        return $this->belongsTo(Pembelian::class);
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
