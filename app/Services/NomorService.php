<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pemberi nomor dokumen.
 *
 * Nomor diambil dengan mengunci barisnya (SELECT ... FOR UPDATE), bukan dengan
 * menghitung MAX(nomor)+1. Bedanya baru terasa saat dua kasir menyimpan faktur
 * pada detik yang sama: cara MAX memberi keduanya nomor yang sama, lalu salah
 * satunya gagal disimpan karena nomor harus unik — dan yang gagal biasanya
 * adalah yang pelanggannya sudah menunggu di depan meja.
 *
 * Bentuk nomor: AWALAN/TAHUN/BULAN/URUT, misalnya FJ/2026/08/0001.
 */
class NomorService
{
    /** Awalan bawaan tiap jenis dokumen. */
    private const AWALAN = [
        'jurnal' => 'JU',
        'kas_masuk' => 'KM',
        'kas_keluar' => 'KK',
        'transfer' => 'TF',
        'penjualan' => 'FJ',
        'pembelian' => 'FB',
        'retur_jual' => 'RJ',
        'retur_beli' => 'RB',
        'terima' => 'BM',      // bukti terima uang
        'bayar' => 'BK',       // bukti keluar uang
        'penyusutan' => 'JP',
        'penyesuaian' => 'JS',
        'penutup' => 'JT',
        'saldo_awal' => 'SA',
        'aset' => 'AT',
    ];

    /**
     * Nomor berikutnya untuk sebuah jenis dokumen pada tanggal tertentu.
     *
     * Wajib dipanggil di dalam transaksi basis data. Kuncinya baru dilepas saat
     * transaksi selesai; tanpa transaksi, dua permintaan bisa lolos berbarengan.
     */
    public function berikutnya(string $jenis, string|Carbon $tanggal): string
    {
        $tanggal = $tanggal instanceof Carbon ? $tanggal : Carbon::parse($tanggal);
        $tahun = (int) $tanggal->year;
        $bulan = (int) $tanggal->month;
        $awalan = self::AWALAN[$jenis] ?? strtoupper(substr($jenis, 0, 2));

        return DB::connection('tenant')->transaction(function () use ($jenis, $tahun, $bulan, $awalan) {
            $baris = DB::connection('tenant')->table('nomor_urut')
                ->where('jenis', $jenis)
                ->where('tahun', $tahun)
                ->where('bulan', $bulan)
                ->lockForUpdate()
                ->first();

            if (! $baris) {
                // Dua permintaan pertama untuk bulan yang sama bisa sampai di
                // sini bersamaan. Yang kalah akan ditolak oleh indeks unik,
                // lalu membaca ulang baris yang baru saja dibuat lawannya.
                try {
                    DB::connection('tenant')->table('nomor_urut')->insert([
                        'jenis' => $jenis,
                        'tahun' => $tahun,
                        'bulan' => $bulan,
                        'awalan' => $awalan,
                        'urutan' => 0,
                        'panjang' => 4,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Sudah dibuat proses lain — lanjut membacanya di bawah.
                }

                $baris = DB::connection('tenant')->table('nomor_urut')
                    ->where('jenis', $jenis)
                    ->where('tahun', $tahun)
                    ->where('bulan', $bulan)
                    ->lockForUpdate()
                    ->first();
            }

            $urutan = (int) $baris->urutan + 1;

            DB::connection('tenant')->table('nomor_urut')
                ->where('id', $baris->id)
                ->update(['urutan' => $urutan, 'updated_at' => now()]);

            return sprintf(
                '%s/%d/%02d/%s',
                $baris->awalan ?: $awalan,
                $tahun,
                $bulan,
                str_pad((string) $urutan, (int) $baris->panjang, '0', STR_PAD_LEFT),
            );
        });
    }

    /**
     * Menaikkan penghitung agar melewati nomor yang sudah dipakai.
     *
     * Dipakai setelah impor data lama: kalau pembukuan sebelumnya sudah
     * memakai FJ/2026/08/0125, nomor berikutnya harus 0126, bukan 0001.
     */
    public function majukan(string $jenis, int $tahun, int $bulan, int $sampai): void
    {
        DB::connection('tenant')->table('nomor_urut')
            ->where('jenis', $jenis)
            ->where('tahun', $tahun)
            ->where('bulan', $bulan)
            ->where('urutan', '<', $sampai)
            ->update(['urutan' => $sampai, 'updated_at' => now()]);
    }
}
