<?php

namespace App\Models;

/**
 * Bukti transaksi yang diunggah: foto nota, rekening koran, faktur pemasok.
 *
 * Berkasnya sendiri tidak disimpan di sini melainkan di disk "lampiran", yang
 * akarnya diarahkan ke direktori milik usaha yang sedang dibuka. Baris ini
 * hanya menyimpan keterangannya.
 *
 * Seluruh penanganan berkasnya lewat LampiranService — termasuk penghapusan,
 * sebab menghapus baris tanpa menghapus berkasnya akan meninggalkan berkas
 * yatim yang tidak bisa dilihat siapa pun tetapi tetap memakan cakram.
 */
class Lampiran extends ModelUsaha
{
    protected $table = 'lampiran';

    public function gambar(): bool
    {
        return str_starts_with((string) $this->tipe_mime, 'image/');
    }

    public function ukuranTerbaca(): string
    {
        $b = (int) $this->ukuran;

        return match (true) {
            $b >= 1048576 => round($b / 1048576, 1).' MB',
            $b >= 1024 => round($b / 1024).' KB',
            default => $b.' B',
        };
    }
}
