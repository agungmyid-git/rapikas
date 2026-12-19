<?php

namespace App\Services\GoogleDrive;

use App\Models\SalinanDrive;
use App\Services\PaketData;
use App\Services\PencatatAktivitas;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Support\Facades\Auth;

/**
 * Salinan otomatis seluruh data pembukuan ke Google Drive milik pemilik usaha.
 *
 * ZIP-nya persis hasil "Unduh Semua Data" (PaketData). Ditaruh di satu folder
 * "RapiKas - <nama usaha>" yang dibuat RapiKas, dan hanya 12 salinan terbaru
 * yang dibiarkan. Izinnya drive.file, sehingga RapiKas tidak pernah bisa
 * membaca berkas lain di Drive pemilik.
 *
 * Bekerja pada usaha yang sedang dibuka (PengelolaUsaha).
 */
class SalinanDriveService
{
    public function __construct(
        private KlienDrive $klien,
        private PaketData $paket,
        private PengelolaUsaha $pengelola,
        private PencatatAktivitas $jejak,
    ) {}

    public function sambungan(): ?SalinanDrive
    {
        return SalinanDrive::first();
    }

    /** Menyimpan sambungan baru dari kode izin Google. */
    public function hubungkan(string $kode): SalinanDrive
    {
        $hasil = $this->klien->tukarKode($kode);

        if (! str_contains($hasil['izin'], 'drive.file')) {
            $this->klien->cabut($hasil['token_penyegar']);

            throw new GalatDrive('Izin ke Google Drive tidak dicentang di layar Google. Ulangi dan centang izin Drive-nya.');
        }

        $lama = $this->sambungan();
        if ($lama && $lama->token_penyegar !== $hasil['token_penyegar']) {
            $this->klien->cabut($lama->token_penyegar);
        }

        $pengguna = Auth::user();
        $sambungan = SalinanDrive::updateOrCreate([], [
            'token_penyegar' => $hasil['token_penyegar'],
            'email_google' => $hasil['email'],
            'folder_id' => $lama?->folder_id,
            'frekuensi' => $lama?->frekuensi ?? 'mingguan',
            'dihubungkan_oleh' => $pengguna?->id,
            'dihubungkan_oleh_nama' => $pengguna?->nama,
            'galat_terakhir' => null,
        ]);

        $this->jejak->catat('diubah', 'Menghubungkan salinan otomatis ke Google Drive '.($hasil['email'] ?? ''));

        return $sambungan;
    }

    public function putuskan(): void
    {
        $sambungan = $this->sambungan();
        if (! $sambungan) {
            return;
        }

        $this->klien->cabut($sambungan->token_penyegar);
        $email = $sambungan->email_google;
        $sambungan->delete();

        $this->jejak->catat('diubah', 'Memutus salinan otomatis ke Google Drive '.($email ?? ''));
    }

    /**
     * Mengirim satu salinan sekarang.
     *
     * Galat dicatat pada sambungan (supaya terlihat di halaman pengaturan) lalu
     * dilempar ulang. Izin yang dicabut membuat sambungan dihapus: menyimpan
     * token mati hanya menghasilkan galat yang sama setiap hari.
     */
    public function kirim(SalinanDrive $sambungan): string
    {
        $usaha = $this->pengelola->wajib();
        $sambungan->update(['terakhir_dicoba_at' => now()]);
        $paket = null;

        try {
            $token = $this->klien->tokenAkses($sambungan->token_penyegar);

            if (! $sambungan->folder_id || ! $this->klien->folderAda($token, $sambungan->folder_id)) {
                $sambungan->folder_id = $this->klien->buatFolder($token, 'RapiKas - '.$usaha->nama);
            }

            $paket = $this->paket->buat();
            $id = $this->klien->unggah($token, $sambungan->folder_id, $paket['berkas'], $paket['nama']);

            foreach (array_slice($this->klien->isiFolder($token, $sambungan->folder_id), SalinanDrive::SIMPAN) as $lama) {
                $this->klien->hapus($token, $lama['id']);
            }

            $sambungan->fill(['terakhir_berhasil_at' => now(), 'galat_terakhir' => null])->save();

            $this->jejak->catat('salinan-drive', "Salinan data terkirim ke Google Drive ({$paket['nama']})");

            return $id;
        } catch (IzinDicabut $e) {
            $sambungan->delete();
            $this->jejak->catat('salinan-drive', 'Salinan ke Google Drive berhenti: izin dicabut dari akun Google');

            throw $e;
        } catch (GalatDrive $e) {
            $sambungan->update(['galat_terakhir' => $e->getMessage()]);

            throw $e;
        } finally {
            if ($paket && is_file($paket['berkas'])) {
                @unlink($paket['berkas']);
            }
        }
    }
}
