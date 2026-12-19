<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Aset tetap dan perhitungan penyusutannya.
 *
 * Penyusutan garis lurus: (harga perolehan − nilai residu) dibagi umur manfaat
 * dalam bulan. Bulan pertama penyusutan adalah bulan sesudah perolehan — aset
 * yang dibeli tanggal 20 tidak disusutkan penuh untuk bulan itu, dan menghitung
 * sepersepuluh bulan hanya menambah rumit tanpa mengubah laporan tahunannya.
 */
class AsetTetap extends ModelUsaha
{
    protected $table = 'aset_tetap';

    public const AKTIF = 'aktif';

    public const DILEPAS = 'dilepas';

    public const DIHENTIKAN = 'dihentikan';

    protected function casts(): array
    {
        return [
            'tanggal_perolehan' => 'date',
            'tanggal_pelepasan' => 'date',
            'harga_perolehan' => 'decimal:2',
            'nilai_residu' => 'decimal:2',
            'nilai_pelepasan' => 'decimal:2',
            'akumulasi' => 'decimal:2',
        ];
    }

    public function penyusutan(): HasMany
    {
        return $this->hasMany(Penyusutan::class, 'aset_id')->orderBy('tanggal');
    }

    public function akunAset(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_aset_id');
    }

    public function akunAkumulasi(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_akumulasi_id');
    }

    public function akunBeban(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_beban_id');
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->where('status', self::AKTIF);
    }

    /** Nilai yang disusutkan: harga perolehan dikurangi nilai residu. */
    public function dasarPenyusutan(): float
    {
        return round((float) $this->harga_perolehan - (float) $this->nilai_residu, 2);
    }

    public function penyusutanPerBulan(): float
    {
        return $this->umur_bulan > 0
            ? round($this->dasarPenyusutan() / $this->umur_bulan, 2)
            : 0.0;
    }

    public function nilaiBuku(): float
    {
        return round((float) $this->harga_perolehan - (float) $this->akumulasi, 2);
    }

    public function tersusutPenuh(): bool
    {
        return (float) $this->akumulasi >= $this->dasarPenyusutan() - 0.004;
    }

    /**
     * Beban penyusutan untuk sebuah bulan.
     *
     * Nol sebelum bulan pertama dan sesudah tersusut penuh. Bulan terakhir
     * mengambil sisanya, supaya akumulasi berhenti tepat pada dasar penyusutan
     * dan tidak melewatinya karena pembulatan yang menumpuk tiap bulan.
     */
    public function bebanUntuk(Carbon $akhirBulan): float
    {
        if ($this->status !== self::AKTIF || $this->tersusutPenuh()) {
            return 0.0;
        }

        $mulai = $this->tanggal_perolehan->copy()->startOfMonth()->addMonth();

        if ($akhirBulan->lt($mulai)) {
            return 0.0;
        }

        $sisa = round($this->dasarPenyusutan() - (float) $this->akumulasi, 2);

        return min($this->penyusutanPerBulan(), $sisa);
    }
}
