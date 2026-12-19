<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Menyimpan dan membuang gambar yang diunggah pengguna.
 *
 * Dipakai foto profil orang dan logo usaha. Keduanya mengikuti aturan yang
 * sama, dan menuliskannya dua kali berarti suatu hari yang satu diperbaiki
 * sementara yang lain tertinggal.
 *
 * Yang bukan urusan kelas ini: memutuskan berkas mana yang boleh diterima.
 * Itu pekerjaan aturan validasi di controller, yang menolak berkas bukan
 * gambar dan yang terlalu besar sebelum sampai kemari.
 */
class GambarUnggahan
{
    /**
     * Ekstensi ditentukan dari jenis isi berkasnya lewat peta tertutup, bukan
     * dari extension() yang menebak dan bisa mengembalikan kosong untuk nama
     * yang tidak biasa. Jenis di luar peta ini tidak akan sampai ke sini —
     * aturan mimes sudah menolaknya — dan jpg dipakai sebagai jaring terakhir
     * supaya berkas tidak pernah tersimpan tanpa ekstensi.
     */
    private const EKSTENSI = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Menyimpan gambar ke dalam folder yang diminta, mengembalikan jalurnya.
     *
     * Nama berkasnya dibangkitkan, bukan memakai nama unggahan. Nama dari luar
     * bisa memuat jalur, huruf yang tidak sah di sistem berkas, atau menabrak
     * berkas milik orang lain yang kebetulan bernama sama.
     */
    public static function simpan(UploadedFile $berkas, string $folder): string
    {
        $ekstensi = self::EKSTENSI[$berkas->getMimeType()] ?? 'jpg';

        return $berkas->storeAs($folder, Str::uuid().'.'.$ekstensi, 'public');
    }

    /** Membuang berkas bila memang ada. Kolom yang kosong bukan galat. */
    public static function buang(?string $jalur): void
    {
        if ($jalur && Storage::disk('public')->exists($jalur)) {
            Storage::disk('public')->delete($jalur);
        }
    }

    /**
     * Mengganti gambar lama dengan yang baru, mengembalikan jalur barunya.
     *
     * Yang lama dibuang sesudah yang baru tersimpan, bukan sebelumnya. Kalau
     * urutannya dibalik dan penyimpanan gagal, penggunanya kehilangan gambar
     * lamanya tanpa mendapat yang baru.
     */
    public static function ganti(UploadedFile $berkas, ?string $lama, string $folder): string
    {
        $baru = self::simpan($berkas, $folder);

        self::buang($lama);

        return $baru;
    }
}
