<?php

namespace App\Models;

use App\Models\Concerns\Dilampiri;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penerimaan atau pengeluaran uang untuk melunasi faktur.
 *
 * Pembayaran tidak pernah menyentuh akun pendapatan atau beban. Ia hanya
 * memindahkan angka dari piutang ke kas, atau dari kas ke utang. Pendapatannya
 * sudah diakui lebih dulu saat faktur diposting — itulah arti basis akrual yang
 * dipakai SAK EMKM, dan itu pula kesalahan yang paling sering terjadi pada
 * pembukuan UMKM: pelunasan piutang dicatat sekali lagi sebagai pendapatan.
 */
class Pembayaran extends ModelUsaha
{
    use Dilampiri;

    protected $table = 'pembayaran';

    public const MASUK = 'masuk';

    public const KELUAR = 'keluar';

    public const DRAF = 'draf';

    public const DIPOSTING = 'diposting';

    public const DIBATALKAN = 'dibatalkan';

    public const METODE = [
        'tunai' => 'Tunai',
        'transfer' => 'Transfer Bank',
        'qris' => 'QRIS',
        'kartu' => 'Kartu Debit/Kredit',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jumlah' => 'decimal:2',
            'diposting_at' => 'datetime',
        ];
    }

    public function alokasi(): HasMany
    {
        return $this->hasMany(PembayaranAlokasi::class);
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

    public function scopeDiposting(Builder $q): Builder
    {
        return $q->where('status', self::DIPOSTING);
    }

    public function sudahDiposting(): bool
    {
        return $this->status === self::DIPOSTING;
    }

    /** Bagian pembayaran yang belum ditunjuk ke faktur mana pun. */
    public function belumDialokasikan(): float
    {
        return round((float) $this->jumlah - (float) $this->alokasi()->sum('jumlah'), 2);
    }
}
