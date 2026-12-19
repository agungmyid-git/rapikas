<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris debit atau kredit di dalam sebuah bukti jurnal. */
class JurnalBaris extends ModelUsaha
{
    protected $table = 'jurnal_baris';

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'kredit' => 'decimal:2',
        ];
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class);
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }

    public function rekonsiliasi(): BelongsTo
    {
        return $this->belongsTo(Rekonsiliasi::class);
    }

    /** Sudah dicocokkan dengan rekening koran. */
    public function sudahDirekonsiliasi(): bool
    {
        return $this->rekonsiliasi_id !== null;
    }

    /** Nilai baris ini menurut saldo normal akunnya, bertanda. */
    public function nilai(): float
    {
        return $this->akun->saldoDari((float) $this->debit, (float) $this->kredit);
    }
}
