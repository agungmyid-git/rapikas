<?php

namespace App\Http\Controllers;

use App\Models\SalinanDrive;
use App\Services\GoogleDrive\GalatDrive;
use App\Services\GoogleDrive\KlienDrive;
use App\Services\GoogleDrive\SalinanDriveService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pengaturan › Salinan ke Google Drive. Hanya pemilik usaha.
 */
class SalinanDriveController extends Controller
{
    public function __construct(private SalinanDriveService $salinan, private KlienDrive $klien) {}

    public function tampil()
    {
        return view('pengaturan.salinan-drive', [
            'aktif' => KlienDrive::aktif(),
            'sambungan' => $this->salinan->sambungan(),
        ]);
    }

    public function hubungkan(Request $request)
    {
        abort_unless(KlienDrive::aktif(), 404);

        $state = Str::random(40);
        $request->session()->put('salinan_drive_state', $state);

        return redirect()->away($this->klien->urlIzin($state));
    }

    /** Google mengembalikan pemilik ke sini setelah memberi (atau menolak) izin. */
    public function kembali(Request $request)
    {
        abort_unless(KlienDrive::aktif(), 404);

        $state = $request->session()->pull('salinan_drive_state');
        if (! $state || ! hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('salinan-drive.tampil')
                ->with('galat', 'Permintaan izin kedaluwarsa atau tidak sah. Ulangi dari tombol Hubungkan.');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('salinan-drive.tampil')
                ->with('galat', 'Izin Google Drive tidak diberikan. Tidak ada yang berubah.');
        }

        try {
            $sambungan = $this->salinan->hubungkan($request->query('code'));
        } catch (GalatDrive $e) {
            return redirect()->route('salinan-drive.tampil')->with('galat', $e->getMessage());
        }

        // Salinan pertama langsung dikirim, supaya pemilik bisa memastikan
        // hasilnya di Drive tanpa menunggu jadwal.
        try {
            $this->salinan->kirim($sambungan);
            $pesan = 'Google Drive tersambung, dan salinan pertama sudah terkirim ke folder "RapiKas - '
                .app(\App\Tenancy\PengelolaUsaha::class)->wajib()->nama.'".';
        } catch (GalatDrive $e) {
            return redirect()->route('salinan-drive.tampil')
                ->with('galat', 'Google Drive tersambung, tetapi salinan pertama gagal: '.$e->getMessage());
        }

        return redirect()->route('salinan-drive.tampil')->with('pesan', $pesan);
    }

    public function simpan(Request $request)
    {
        $data = $request->validate([
            'frekuensi' => ['required', 'in:'.implode(',', array_keys(SalinanDrive::FREKUENSI))],
        ]);

        $sambungan = $this->salinan->sambungan();
        abort_unless($sambungan, 404);
        $sambungan->update($data);

        return back()->with('pesan', 'Jadwal salinan disimpan: '.strtolower(SalinanDrive::FREKUENSI[$data['frekuensi']]).'.');
    }

    public function kirimSekarang()
    {
        $sambungan = $this->salinan->sambungan();
        abort_unless($sambungan, 404);

        try {
            $this->salinan->kirim($sambungan);
        } catch (GalatDrive $e) {
            return back()->with('galat', $e->getMessage());
        }

        return back()->with('pesan', 'Salinan terkirim ke Google Drive.');
    }

    public function putuskan()
    {
        $this->salinan->putuskan();

        return back()->with('pesan', 'Google Drive diputus. Salinan yang sudah ada di Drive Anda tidak dihapus.');
    }
}
