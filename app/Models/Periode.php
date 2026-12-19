<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Periode bulanan.
 *
 * Periode yang ditutup mengunci seluruh jurnal bertanggal di dalamnya. Inilah
 * satu-satunya pengaman terhadap laporan yang sudah diserahkan berubah diam-
 * diam sesudahnya — tanpa penguncian, memasukkan satu nota tertinggal bulan
 * lalu akan membuat laporan bulan itu berbeda dari yang sudah dicetak.
 */
class Periode extends ModelUsaha
{
    protected $table = 'periode';

    public const TERBUKA = 'terbuka';

    public const DITUTUP = 'ditutup';

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'ditutup_at' => 'datetime',
        ];
    }

    public function tahunBuku(): BelongsTo
    {
        return $this->belongsTo(TahunBuku::class);
    }

    public static function untukTanggal(string $tanggal): ?self
    {
        return static::whereDate('tanggal_mulai', '<=', $tanggal)
            ->whereDate('tanggal_selesai', '>=', $tanggal)
            ->first();
    }

    public function terbuka(): bool
    {
        return $this->status === self::TERBUKA;
    }

    /** Periode sebelumnya harus sudah ditutup sebelum periode ini boleh ditutup. */
    public function sebelumnya(): ?self
    {
        return static::whereDate('tanggal_selesai', '<', $this->tanggal_mulai)
            ->orderByDesc('tanggal_selesai')
            ->first();
    }
}
