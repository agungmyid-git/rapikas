<?php

namespace App\Http\Controllers;

use App\Services\PaketData;
use App\Services\PencatatAktivitas;

/**
 * "Unduh semua data": seluruh isi pembukuan satu usaha dalam satu berkas ZIP.
 *
 * Data pembukuan milik pemilik usaha, bukan milik RapiKas. Pemilik harus bisa
 * mengambil semuanya kapan saja — untuk disimpan sendiri, diolah di Excel,
 * diserahkan ke akuntan, atau dibawa pindah — tanpa meminta kepada siapa pun.
 * Isi ZIP-nya disusun PaketData.
 *
 * Hanya pemilik usaha yang boleh mengunduh, dan setiap unduhan dicatat di
 * Jejak Aktivitas.
 */
class UnduhDataController extends Controller
{
    public function tampil()
    {
        return view('pengaturan.unduh-data');
    }

    public function unduh(PaketData $paket, PencatatAktivitas $jejak)
    {
        $hasil = $paket->buat();

        $jejak->catat('unduh-data', 'Mengunduh seluruh data pembukuan ('.$hasil['tabel'].' tabel, '
            .$hasil['lampiran'].' lampiran)');

        return response()->download($hasil['berkas'], $hasil['nama'], ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }
}
