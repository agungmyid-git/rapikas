<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Perhitungan PPh Final UMKM satu bulan.
 *
 * PP 55/2022 Pasal 57 mengenakan 0,5% dari peredaran bruto dan bersifat final.
 * Pasal 60 ayat (2) membebaskan peredaran bruto wajib pajak orang pribadi
 * sampai Rp500 juta dalam satu tahun pajak, dan pembebasan itu dihitung atas
 * akumulasi sejak awal tahun — bukan atas omzet bulan berjalan. Karena itu satu
 * bulan bisa sebagian dibebaskan dan sebagian dikenai pajak, yakni bulan ketika
 * akumulasi omzet melewati batas tersebut.
 */
class PajakFinal extends ModelUsaha
{
    protected $table = 'pajak_final';

    public const DIHITUNG = 'dihitung';

    public const DISETOR = 'disetor';

    protected function casts(): array
    {
        return [
            'omzet_bruto' => 'decimal:2',
            'omzet_kumulatif' => 'decimal:2',
            'omzet_dibebaskan' => 'decimal:2',
            'dasar_pengenaan' => 'decimal:2',
            'tarif' => 'decimal:2',
            'jumlah' => 'decimal:2',
            'tanggal_setor' => 'date',
        ];
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
    }

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class);
    }

    /** Batas setor menurut PMK 81/2024: tanggal 15 bulan berikutnya. */
    public function jatuhTempoSetor(): Carbon
    {
        return Carbon::create($this->tahun, $this->bulan, 1)->addMonth()->setDay(15);
    }

    public function terlambat(): bool
    {
        return $this->status === self::DIHITUNG
            && (float) $this->jumlah > 0
            && $this->jatuhTempoSetor()->isPast();
    }

    public function namaBulan(): string
    {
        return nama_bulan($this->bulan).' '.$this->tahun;
    }
}
