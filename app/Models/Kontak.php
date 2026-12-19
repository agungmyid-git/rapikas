<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pelanggan, pemasok, atau keduanya sekaligus. */
class Kontak extends ModelUsaha
{
    protected $table = 'kontak';

    public const JENIS = [
        'pelanggan' => 'Pelanggan',
        'pemasok' => 'Pemasok',
        'keduanya' => 'Pelanggan dan Pemasok',
        'karyawan' => 'Karyawan',
        'lainnya' => 'Lainnya',
    ];

    protected function casts(): array
    {
        return [
            'npwp' => 'encrypted',
            'aktif' => 'boolean',
            'batas_piutang' => 'decimal:2',
        ];
    }

    public function penjualan(): HasMany
    {
        return $this->hasMany(Penjualan::class);
    }

    public function pembelian(): HasMany
    {
        return $this->hasMany(Pembelian::class);
    }

    public function scopePelanggan(Builder $q): Builder
    {
        return $q->whereIn('jenis', ['pelanggan', 'keduanya']);
    }

    public function scopePemasok(Builder $q): Builder
    {
        return $q->whereIn('jenis', ['pemasok', 'keduanya']);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    /** Sisa tagihan yang belum dibayar pelanggan ini. */
    public function sisaPiutang(): float
    {
        return (float) $this->penjualan()
            ->where('status', Penjualan::DIPOSTING)
            ->where('cara_bayar', 'kredit')
            ->selectRaw('COALESCE(SUM(total - diretur - terbayar), 0) as sisa')
            ->value('sisa');
    }

    public function sisaUtang(): float
    {
        return (float) $this->pembelian()
            ->where('status', Pembelian::DIPOSTING)
            ->where('cara_bayar', 'kredit')
            ->selectRaw('COALESCE(SUM(total - diretur - terbayar), 0) as sisa')
            ->value('sisa');
    }

    public function melampauiBatas(float $tambahan = 0): bool
    {
        return (float) $this->batas_piutang > 0
            && $this->sisaPiutang() + $tambahan > (float) $this->batas_piutang;
    }
}
