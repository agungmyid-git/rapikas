<?php

namespace App\Services\Exceptions;

use RuntimeException;

/**
 * Aturan pembukuan yang dilanggar.
 *
 * Pesannya ditulis untuk dibaca pemilik usaha, bukan untuk pengembang: sebutkan
 * apa yang salah dan apa yang harus dilakukan, bukan nama kelas atau kolom.
 * Pesan inilah yang muncul apa adanya di layar.
 */
class GalatPembukuan extends RuntimeException
{
    public function render($request)
    {
        return $request->expectsJson()
            ? response()->json(['pesan' => $this->getMessage()], 422)
            : back()->withInput()->with('galat', $this->getMessage());
    }
}
