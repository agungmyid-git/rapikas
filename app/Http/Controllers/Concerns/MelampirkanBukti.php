<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Exceptions\GalatPembukuan;
use App\Services\LampiranService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Foto nota yang ikut dikirim bersama formulir dokumen (kotak "Isi dari foto
 * nota", komponen <x-foto-nota>). Dilampirkan sesudah dokumennya tersimpan.
 */
trait MelampirkanBukti
{
    /** Dipanggil sebelum dokumen dibuat, supaya berkas yang salah tidak meninggalkan dokumen setengah jadi. */
    protected function sahkanBukti(Request $request): void
    {
        $request->validate([
            'bukti' => ['nullable', 'file', 'max:'.(LampiranService::UKURAN_MAKSIMUM / 1024),
                'mimes:'.implode(',', array_merge(array_values(LampiranService::TIPE), ['jpeg'])),
            ],
        ], [], ['bukti' => 'foto nota']);
    }

    /**
     * Gagal melampirkan tidak membatalkan dokumennya — pengguna diberi tahu dan
     * bisa melampirkan ulang dari halaman dokumen.
     */
    protected function lampirkanBukti(Request $request, Model $dokumen, RedirectResponse $arah): RedirectResponse
    {
        if (! $request->hasFile('bukti')) {
            return $arah;
        }

        try {
            app(LampiranService::class)->unggah($dokumen, $request->file('bukti'));
        } catch (GalatPembukuan $e) {
            return $arah->with('galat', 'Dokumen tersimpan, tetapi foto nota tidak terlampir: '.$e->getMessage());
        }

        return $arah;
    }
}
