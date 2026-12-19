<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tahun buku.
 *
 * Menutup tahun buku menjalankan jurnal penutup: saldo pendapatan dan beban
 * dipindahkan ke Saldo Laba, sehingga tahun berikutnya dimulai dari nol untuk
 * akun laba rugi dan meneruskan saldo untuk akun neraca.
 */
class TahunBuku extends ModelUsaha
{
    protected $table = 'tahun_buku';

    public const TERBUKA = 'terbuka';

    public const DITUTUP = 'ditutup';

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'aktif' => 'boolean',
            'ditutup_at' => 'datetime',
        ];
    }

    public function periode(): HasMany
    {
        return $this->hasMany(Periode::class)->orderBy('bulan');
    }

    public static function aktif(): ?self
    {
        return static::where('aktif', true)->first();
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
}
