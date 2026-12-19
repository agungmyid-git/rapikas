<?php

namespace App\Http\Controllers;

use App\Models\Lampiran;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\LampiranService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Mengunggah, menampilkan, dan menghapus bukti transaksi.
 *
 * Berkasnya dilayani lewat sini, bukan lewat alamat langsung. Lampiran adalah
 * model pembukuan, sehingga pencarian menurut id hanya menemukan lampiran milik
 * usaha yang sedang dibuka — id milik usaha lain tidak akan pernah ketemu.
 * Pemisahannya bukan hasil penyaringan, melainkan karena tabelnya memang tidak
 * pernah bertemu.
 */
class LampiranController extends Controller
{
    public function __construct(private LampiranService $lampiran) {}

    public function unggah(Request $request)
    {
        $data = $request->validate([
            'objek_jenis' => ['required', 'string', 'in:'.implode(',', array_keys(LampiranService::DAPAT_DILAMPIRI))],
            'objek_id' => ['required', 'integer'],
            'berkas' => ['required', 'file'],
        ], [], ['berkas' => 'berkas lampiran']);

        $kelas = LampiranService::DAPAT_DILAMPIRI[$data['objek_jenis']];
        $objek = $kelas::findOrFail($data['objek_id']);

        $this->lampiran->unggah($objek, $request->file('berkas'));

        return back()->with('pesan', 'Bukti terlampir.');
    }

    /**
     * Menampilkan berkasnya.
     *
     * Berkas disimpan terenkripsi, jadi isinya dibuka di memori lalu dikirim.
     * Batas 5 MB per lampiran membuat itu tetap ringan.
     */
    public function tampil(Lampiran $lampiran): Response
    {
        $disk = $this->lampiran->disk();

        if (! $disk->exists($lampiran->jalur)) {
            throw new GalatPembukuan(
                "Berkas {$lampiran->nama_berkas} tidak ditemukan lagi di penyimpanan. "
                .'Kemungkinan besar ia terhapus dari luar sistem.'
            );
        }

        $nama = str_replace('"', '', $lampiran->nama_berkas);

        return response($this->lampiran->isi($lampiran->jalur), 200, [
            'Content-Type' => $lampiran->tipe_mime,
            'Content-Disposition' => 'inline; filename="'.$nama.'"',
            'X-Content-Type-Options' => 'nosniff',

            // Tidak boleh disimpan cache bersama: isinya milik satu usaha saja.
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    public function hapus(Lampiran $lampiran)
    {
        $nama = $lampiran->nama_berkas;

        $this->lampiran->hapus($lampiran);

        return back()->with('pesan', "Lampiran {$nama} dihapus.");
    }
}
