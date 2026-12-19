<?php

namespace App\Models;

use App\Services\BukuBesarService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tempat uang disimpan: laci kasir, rekening bank, dompet digital.
 *
 * Saldonya tidak pernah disimpan di tabel ini. Ia selalu dibaca dari buku besar
 * akun yang ditunjuknya, supaya tidak mungkin ada dua angka saldo yang berbeda
 * untuk kas yang sama.
 */
class AkunKas extends ModelUsaha
{
    protected $table = 'akun_kas';

    public const JENIS = [
        'kas' => 'Kas Tunai',
        'bank' => 'Rekening Bank',
        'ewallet' => 'Dompet Digital',
    ];

    protected function casts(): array
    {
        return [
            'no_rekening' => 'encrypted',
            'utama' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    public function saldo(?string $sampai = null): float
    {
        return app(BukuBesarService::class)->saldo($this->akun_id, $sampai);
    }

    public function label(): string
    {
        return $this->jenis === 'bank' && $this->no_rekening
            ? $this->nama.' ('.$this->no_rekening.')'
            : $this->nama;
    }
}
