<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Barang yang dikembalikan kepada pemasok.
 *
 * Retur tidak punya tahap draf. Pengembalian barang adalah peristiwa yang sudah
 * terjadi di depan meja, bukan rencana yang perlu ditinjau dulu; kasir mencatat
 * dan selesai. Kalau ternyata keliru, retur dibatalkan — dan pembatalannya
 * mengembalikan stok serta sisa tagihan seperti semula.
 */
class ReturPembelian extends ModelUsaha
{
    protected $table = 'retur_pembelian';

    public const DIPOSTING = 'diposting';

    public const DIBATALKAN = 'dibatalkan';

    public const POTONG_TAGIHAN = 'potong_tagihan';

    public const UANG_KEMBALI = 'uang_kembali';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'subtotal' => 'decimal:2',
            'ppn' => 'decimal:2',
            'total' => 'decimal:2',
            'total_hpp' => 'decimal:2',
            'diposting_at' => 'datetime',
        ];
    }

    public function baris(): HasMany
    {
        return $this->hasMany(ReturPembelianBaris::class, 'retur_pembelian_id')->orderBy('urutan')->orderBy('id');
    }

    public function pembelian(): BelongsTo
    {
        return $this->belongsTo(Pembelian::class);
    }

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }

    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(AkunKas::class, 'akun_kas_id');
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class);
    }

    public function scopeBerlaku(Builder $q): Builder
    {
        return $q->where('status', self::DIPOSTING);
    }

    public function berlaku(): bool
    {
        return $this->status === self::DIPOSTING;
    }

    public function uangKembali(): bool
    {
        return $this->cara_kembali === self::UANG_KEMBALI;
    }
}
