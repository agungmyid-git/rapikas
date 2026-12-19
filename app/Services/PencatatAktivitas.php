<?php

namespace App\Services;

use App\Models\LogAktivitas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Pencatat jejak perubahan.
 *
 * Nama pengguna ikut disalin, bukan hanya id-nya. Akun pengguna tinggal di
 * basis data pusat sehingga tidak bisa dijadikan foreign key dari sini; kalau
 * kelak akunnya dihapus, jejaknya harus tetap terbaca oleh orang yang
 * memeriksanya bertahun-tahun kemudian.
 */
class PencatatAktivitas
{
    public function catat(
        string $aksi,
        string $keterangan,
        ?Model $objek = null,
        ?array $sebelum = null,
        ?array $sesudah = null,
    ): void {
        $pengguna = Auth::user();

        LogAktivitas::create([
            'user_id' => $pengguna?->id,
            'user_nama' => $pengguna?->nama,
            'aksi' => $aksi,
            'keterangan' => $keterangan,
            'objek_jenis' => $objek ? class_basename($objek) : null,
            'objek_id' => $objek?->getKey(),
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
            'ip' => Request::ip(),
        ]);
    }
}
