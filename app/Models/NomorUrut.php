<?php

namespace App\Models;

/** Nomor terakhir tiap jenis dokumen. Diisi dan dibaca hanya oleh NomorService. */
class NomorUrut extends ModelUsaha
{
    protected $table = 'nomor_urut';
}
