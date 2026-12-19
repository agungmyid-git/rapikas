<?php

namespace App\Models;

/**
 * Sambungan Google Drive pemilik usaha untuk salinan data otomatis.
 * Paling banyak satu baris per usaha.
 */
class SalinanDrive extends ModelUsaha
{
    public const FREKUENSI = [
        'harian' => 'Setiap hari',
        'mingguan' => 'Setiap minggu',
        'bulanan' => 'Setiap bulan',
    ];

    /** Jumlah salinan yang dibiarkan di Drive; yang lebih tua dibuang. */
    public const SIMPAN = 12;

    protected $table = 'salinan_drive';

    protected $guarded = ['id'];

    protected $hidden = ['token_penyegar'];

    protected function casts(): array
    {
        return [
            'token_penyegar' => 'encrypted',
            'terakhir_berhasil_at' => 'datetime',
            'terakhir_dicoba_at' => 'datetime',
        ];
    }

    /** Sudah waktunya mengirim salinan berikutnya? */
    public function jatuhTempo(): bool
    {
        if (! $this->terakhir_berhasil_at) {
            return true;
        }

        $jeda = match ($this->frekuensi) {
            'harian' => now()->subDay(),
            'bulanan' => now()->subMonthNoOverflow(),
            default => now()->subWeek(),
        };

        // Kelonggaran satu jam supaya jadwal harian yang bergeser beberapa
        // menit tidak membuat salinan terlewat satu siklus penuh.
        return $this->terakhir_berhasil_at->lte($jeda->addHour());
    }
}
