<?php

namespace App\Models;

use App\Models\Concerns\Dilampiri;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Faktur penjualan.
 *
 * Status dokumen (draf, diposting, dibatalkan) sengaja dipisahkan dari keadaan
 * pelunasan (belum, sebagian, lunas). Yang pertama menyangkut apakah dokumen
 * sudah masuk buku besar; yang kedua menyangkut apakah uangnya sudah diterima.
 * Menggabungkan keduanya ke satu kolom membuat faktur yang dibatalkan setelah
 * dibayar sebagian tidak punya status yang benar.
 */
class Penjualan extends ModelUsaha
{
    use Dilampiri;

    protected $table = 'penjualan';

    public const DRAF = 'draf';

    public const DIPOSTING = 'diposting';

    public const DIBATALKAN = 'dibatalkan';

    public const TUNAI = 'tunai';

    public const KREDIT = 'kredit';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jatuh_tempo' => 'date',
            'diposting_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'diskon' => 'decimal:2',
            'biaya_kirim' => 'decimal:2',
            'dpp' => 'decimal:2',
            'ppn' => 'decimal:2',
            'total' => 'decimal:2',
            'terbayar' => 'decimal:2',
            'diretur' => 'decimal:2',
            'total_hpp' => 'decimal:2',
        ];
    }

    public function baris(): HasMany
    {
        return $this->hasMany(PenjualanBaris::class)->orderBy('urutan')->orderBy('id');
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

    public function alokasi(): HasMany
    {
        return $this->hasMany(PembayaranAlokasi::class);
    }

    public function scopeDiposting(Builder $q): Builder
    {
        return $q->where('status', self::DIPOSTING);
    }

    /** Faktur kredit yang masih menyisakan tagihan. */
    public function scopeBelumLunas(Builder $q): Builder
    {
        return $q->diposting()
            ->where('cara_bayar', self::KREDIT)
            ->whereRaw('total - diretur > terbayar');
    }

    public function scopeJatuhTempo(Builder $q, ?string $per = null): Builder
    {
        return $q->belumLunas()->whereDate('jatuh_tempo', '<', $per ?? now()->toDateString());
    }

    public function draf(): bool
    {
        return $this->status === self::DRAF;
    }

    public function sudahDiposting(): bool
    {
        return $this->status === self::DIPOSTING;
    }

    /**
     * Sisa yang masih harus dibayar.
     *
     * Nilai retur yang memotong tagihan ikut dikurangkan. Kolom total sendiri
     * tidak pernah diubah: faktur adalah catatan tentang apa yang dahulu
     * terjadi, dan menulis ulangnya akan membuat nomor yang sudah tercetak di
     * tangan pelanggan tidak lagi cocok dengan yang ada di sistem.
     */
    public function sisa(): float
    {
        return round((float) $this->total - (float) $this->diretur - (float) $this->terbayar, 2);
    }

    public function retur(): HasMany
    {
        return $this->hasMany(ReturPenjualan::class)->orderByDesc('tanggal');
    }

    public function lunas(): bool
    {
        return $this->cara_bayar === self::TUNAI || $this->sisa() <= 0.004;
    }

    public function statusBayar(): string
    {
        if ($this->status === self::DIBATALKAN) {
            return 'dibatalkan';
        }
        if ($this->lunas()) {
            return 'lunas';
        }

        return (float) $this->terbayar > 0 ? 'sebagian' : 'belum';
    }

    public function terlambat(): bool
    {
        return ! $this->lunas()
            && $this->jatuh_tempo
            && $this->jatuh_tempo->isPast();
    }

    public function umurHari(?string $per = null): int
    {
        $per = $per ? Carbon::parse($per) : now();

        return (int) $this->tanggal->diffInDays($per);
    }

    /** Laba kotor faktur ini: penjualan bersih dikurangi harga pokoknya. */
    public function labaKotor(): float
    {
        return round((float) $this->dpp - (float) $this->total_hpp, 2);
    }
}
