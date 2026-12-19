<?php

namespace App\Models;

use App\Models\Concerns\Dilampiri;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bukti jurnal.
 *
 * Selama berstatus draf, jurnal boleh diubah dan dihapus sebebas-bebasnya —
 * ia belum masuk laporan mana pun. Begitu diposting, ia menjadi bagian dari
 * buku besar dan hanya bisa dibatalkan, bukan dihapus.
 */
class Jurnal extends ModelUsaha
{
    use Dilampiri;

    protected $table = 'jurnal';

    public const DRAF = 'draf';

    public const DIPOSTING = 'diposting';

    public const DIBATALKAN = 'dibatalkan';

    public const JENIS = [
        'umum' => 'Jurnal Umum',
        'kas_masuk' => 'Kas Masuk',
        'kas_keluar' => 'Kas Keluar',
        'penjualan' => 'Penjualan',
        'pembelian' => 'Pembelian',
        'pembayaran' => 'Pembayaran',
        'penyesuaian' => 'Penyesuaian',
        'penyusutan' => 'Penyusutan',
        'saldo_awal' => 'Saldo Awal',
        'penutup' => 'Jurnal Penutup',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'diposting_at' => 'datetime',
            'dibatalkan_at' => 'datetime',
            'total_debit' => 'decimal:2',
            'total_kredit' => 'decimal:2',
        ];
    }

    public function baris(): HasMany
    {
        return $this->hasMany(JurnalBaris::class)->orderBy('urutan')->orderBy('id');
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
    }

    /** Hanya jurnal diposting yang masuk buku besar dan laporan. */
    public function scopeDiposting(Builder $q): Builder
    {
        return $q->where('status', self::DIPOSTING);
    }

    public function scopeSampai(Builder $q, string $tanggal): Builder
    {
        return $q->whereDate('tanggal', '<=', $tanggal);
    }

    public function scopeAntara(Builder $q, string $dari, string $sampai): Builder
    {
        return $q->whereBetween('tanggal', [$dari, $sampai]);
    }

    public function draf(): bool
    {
        return $this->status === self::DRAF;
    }

    public function sudahDiposting(): bool
    {
        return $this->status === self::DIPOSTING;
    }

    public function dibatalkan(): bool
    {
        return $this->status === self::DIBATALKAN;
    }

    /**
     * Jurnal yang lahir dari dokumen lain — faktur, pembayaran, penyusutan.
     *
     * Jurnal seperti ini tidak boleh disunting lewat layar jurnal. Kalau boleh,
     * angka di faktur dan angka di jurnalnya bisa berbeda, dan tidak ada cara
     * memutuskan mana yang benar.
     */
    public function dariDokumen(): bool
    {
        return $this->sumber_jenis !== null;
    }

    public function seimbang(): bool
    {
        return round((float) $this->total_debit - (float) $this->total_kredit, 2) === 0.0;
    }

    public function selisih(): float
    {
        return round((float) $this->total_debit - (float) $this->total_kredit, 2);
    }

    public function namaJenis(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }
}
