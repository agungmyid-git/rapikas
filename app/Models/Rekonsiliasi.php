<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu kali pencocokan pembukuan dengan rekening koran.
 *
 * Selama berstatus draf, centangnya masih bisa diubah. Sesudah dinyatakan
 * selesai ia terkunci: baris jurnal yang sudah dicocokkan tidak boleh
 * dibatalkan lagi tanpa membuka rekonsiliasinya lebih dahulu — kalau boleh,
 * saldo yang dahulu sudah dibuktikan cocok dengan bank bisa berubah diam-diam.
 */
class Rekonsiliasi extends ModelUsaha
{
    protected $table = 'rekonsiliasi';

    public const DRAF = 'draf';

    public const SELESAI = 'selesai';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'saldo_koran' => 'decimal:2',
            'saldo_buku' => 'decimal:2',
            'selisih' => 'decimal:2',
            'diselesaikan_at' => 'datetime',
        ];
    }

    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(AkunKas::class, 'akun_kas_id');
    }

    public function baris(): HasMany
    {
        return $this->hasMany(JurnalBaris::class);
    }

    public function scopeSelesai(Builder $q): Builder
    {
        return $q->where('status', self::SELESAI);
    }

    public function draf(): bool
    {
        return $this->status === self::DRAF;
    }

    public function cocok(): bool
    {
        return abs((float) $this->selisih) < 0.005;
    }
}
