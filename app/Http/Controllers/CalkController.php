<?php

namespace App\Http\Controllers;

use App\Models\CatatanCalk;
use App\Services\CalkService;
use App\Services\PencatatAktivitas;
use Illuminate\Http\Request;

/**
 * Menyunting bagian naratif Catatan atas Laporan Keuangan.
 *
 * Yang bisa disunting hanya kalimatnya — rincian angkanya tidak, sebab ia
 * dihitung dari buku besar. Membiarkan angka rincian diketik sendiri berarti
 * membuka jalan bagi catatan yang tidak cocok dengan laporan yang dijelaskannya,
 * dan catatan seperti itu lebih buruk daripada tidak ada catatan sama sekali.
 */
class CalkController extends Controller
{
    public function __construct(
        private CalkService $calk,
        private PencatatAktivitas $pencatat,
    ) {}

    public function sunting()
    {
        return view('laporan.calk-sunting', [
            'kebijakan' => $this->calk->kebijakan(),
            'tambahan' => CatatanCalk::tambahan()->get(),
        ]);
    }

    public function simpan(Request $request)
    {
        $data = $request->validate([
            'kebijakan' => ['nullable', 'array'],
            'kebijakan.*.judul' => ['nullable', 'string', 'max:150'],
            'kebijakan.*.isi' => ['nullable', 'string', 'max:4000'],
            'tambahan' => ['nullable', 'array', 'max:20'],
            'tambahan.*.judul' => ['nullable', 'string', 'max:150'],
            'tambahan.*.isi' => ['nullable', 'string', 'max:4000'],
        ], [], ['kebijakan' => 'kebijakan akuntansi', 'tambahan' => 'catatan tambahan']);

        // Bagian baku yang teksnya sama persis dengan bawaannya tidak disimpan
        // sebagai pengganti. Dengan begitu perbaikan kalimat bawaan kelak tetap
        // sampai ke usaha yang tidak pernah benar-benar mengubahnya.
        $bawaan = $this->calk->kebijakan()->keyBy('kunci');

        foreach ($data['kebijakan'] ?? [] as $kunci => $isi) {
            $asli = $bawaan->get($kunci);

            if (! $asli) {
                continue;
            }

            $teks = trim((string) ($isi['isi'] ?? ''));
            $judul = trim((string) ($isi['judul'] ?? ''));

            $samaDenganBawaan = $teks === trim($asli->baku_isi) && $judul === trim($asli->baku_judul);

            $this->calk->simpanKebijakan($kunci, $judul, $samaDenganBawaan ? null : $teks);
        }

        $this->calk->simpanTambahan($data['tambahan'] ?? []);

        $this->pencatat->catat('diubah', 'Mengubah catatan atas laporan keuangan');

        return redirect()->route('laporan.calk')->with('pesan', 'Catatan diperbarui.');
    }
}
