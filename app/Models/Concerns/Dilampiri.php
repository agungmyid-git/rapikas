<?php

namespace App\Models\Concerns;

use App\Models\Lampiran;
use App\Services\LampiranService;
use Illuminate\Database\Eloquent\Collection;

/**
 * Dokumen yang boleh dilampiri bukti.
 *
 * Selain menyediakan jalan membaca lampirannya, trait ini memastikan berkasnya
 * ikut terbuang saat dokumennya dihapus. Baris yatim di tabel lampiran masih
 * bisa diabaikan; berkas yatim di cakram tidak — ia tidak bisa dilihat siapa
 * pun lagi tetapi tetap memakan tempat, dan tidak ada yang tahu ia ada.
 *
 * Hanya draf yang bisa dihapus. Dokumen yang sudah diposting dibatalkan, dan
 * pembatalan tidak menyentuh lampirannya — buktinya justru masih diperlukan
 * untuk menjelaskan mengapa dibatalkan.
 */
trait Dilampiri
{
    protected static function bootDilampiri(): void
    {
        static::deleting(function ($dokumen) {
            app(LampiranService::class)->hapusUntuk($dokumen);
        });
    }

    /** @return Collection<int,Lampiran> */
    public function lampiran(): Collection
    {
        return app(LampiranService::class)->untuk($this);
    }

    public function punyaLampiran(): bool
    {
        return $this->lampiran()->isNotEmpty();
    }
}
