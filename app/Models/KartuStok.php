<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu mutasi persediaan.
 *
 * Tiap baris membawa keadaan sesudah dirinya: saldo kuantitas, saldo nilai, dan
 * harga pokok rata-rata yang berlaku sejak baris ini. Karena itu kartu stok
 * bisa dibaca sebagai riwayat yang menjelaskan dirinya sendiri — tidak perlu
 * menjumlahkan ulang dari awal untuk tahu harga pokok pada tanggal tertentu.
 */
class KartuStok extends ModelUsaha
{
    protected $table = 'kartu_stok';

    public const JENIS = [
        'saldo_awal' => 'Saldo Awal',
        'pembelian' => 'Pembelian',
        'penjualan' => 'Penjualan',
        'retur_jual' => 'Retur Penjualan',
        'retur_beli' => 'Retur Pembelian',
        'penyesuaian' => 'Penyesuaian Stok',
        'pemakaian' => 'Pemakaian Sendiri',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'qty_masuk' => 'decimal:4',
            'qty_keluar' => 'decimal:4',
            'harga_satuan' => 'decimal:4',
            'nilai_masuk' => 'decimal:2',
            'nilai_keluar' => 'decimal:2',
            'saldo_qty' => 'decimal:4',
            'saldo_nilai' => 'decimal:2',
            'hpp_rata2' => 'decimal:4',
        ];
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class);
    }

    public function namaJenis(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }
}
