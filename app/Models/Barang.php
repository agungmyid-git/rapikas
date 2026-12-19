<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Barang dagangan atau jasa yang dijual. */
class Barang extends ModelUsaha
{
    protected $table = 'barang';

    public const BARANG = 'barang';

    public const JASA = 'jasa';

    protected function casts(): array
    {
        return [
            'harga_jual' => 'decimal:2',
            'harga_beli_terakhir' => 'decimal:2',
            'stok' => 'decimal:4',
            'hpp_rata2' => 'decimal:4',
            'nilai_persediaan' => 'decimal:2',
            'stok_minimum' => 'decimal:4',
            'kena_ppn' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriBarang::class, 'kategori_id');
    }

    public function kartuStok(): HasMany
    {
        return $this->hasMany(KartuStok::class)->orderBy('tanggal')->orderBy('id');
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('aktif', true);
    }

    /** Hanya barang yang stoknya dicatat; jasa tidak punya persediaan. */
    public function scopeBerstok(Builder $q): Builder
    {
        return $q->where('jenis', self::BARANG);
    }

    public function scopeMenipis(Builder $q): Builder
    {
        return $q->berstok()->where('stok_minimum', '>', 0)->whereColumn('stok', '<=', 'stok_minimum');
    }

    public function dicatatStoknya(): bool
    {
        return $this->jenis === self::BARANG;
    }

    public function stokMenipis(): bool
    {
        return $this->dicatatStoknya()
            && (float) $this->stok_minimum > 0
            && (float) $this->stok <= (float) $this->stok_minimum;
    }

    /** Selisih harga jual terhadap harga pokok, dalam persen. */
    public function marginPersen(): ?float
    {
        $hpp = (float) $this->hpp_rata2;

        return $hpp > 0 ? round((((float) $this->harga_jual - $hpp) / $hpp) * 100, 1) : null;
    }

    public function akunPersediaan(): Akun
    {
        return Pengaturan::akunAtau('akun_persediaan', $this->akun_persediaan_id);
    }

    public function akunPenjualan(): Akun
    {
        return Pengaturan::akunAtau('akun_penjualan', $this->akun_penjualan_id);
    }

    public function akunHpp(): Akun
    {
        return Pengaturan::akunAtau('akun_hpp', $this->akun_hpp_id);
    }
}
