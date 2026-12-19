<?php

namespace App\Models;

use App\Models\Concerns\Dilampiri;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uang masuk atau keluar yang bukan pelunasan faktur.
 *
 * Inilah pintu masuk yang paling sering dipakai UMKM: bayar listrik, setor
 * modal, ambil prive, pindahkan uang laci ke bank. Pemakainya cukup memilih
 * "untuk apa" — akun lawannya — tanpa perlu tahu mana yang debit dan mana yang
 * kredit. Jurnalnya dibentuk oleh KasService.
 */
class TransaksiKas extends ModelUsaha
{
    use Dilampiri;

    protected $table = 'transaksi_kas';

    public const MASUK = 'masuk';

    public const KELUAR = 'keluar';

    public const TRANSFER = 'transfer';

    public const DRAF = 'draf';

    public const DIPOSTING = 'diposting';

    public const DIBATALKAN = 'dibatalkan';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jumlah' => 'decimal:2',
            'diposting_at' => 'datetime',
        ];
    }

    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(AkunKas::class, 'akun_kas_id');
    }

    public function akunKasTujuan(): BelongsTo
    {
        return $this->belongsTo(AkunKas::class, 'akun_kas_tujuan_id');
    }

    public function akunLawan(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_lawan_id');
    }

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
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
}
