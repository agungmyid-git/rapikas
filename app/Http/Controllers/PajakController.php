<?php

namespace App\Http\Controllers;

use App\Models\AkunKas;
use App\Models\PajakFinal;
use App\Models\Periode;
use App\Services\PajakService;
use Illuminate\Http\Request;

/** PPh Final UMKM 0,5% menurut PP 55/2022. */
class PajakController extends Controller
{
    public function __construct(private PajakService $pajak) {}

    public function index()
    {
        $tahun = (int) now()->year;

        return view('pajak.index', [
            'daftar' => PajakFinal::with('periode')->orderByDesc('tahun')->orderByDesc('bulan')->get(),
            'periode' => Periode::whereHas('tahunBuku', fn ($q) => $q->where('aktif', true))
                ->orderBy('bulan')->get(),
            'daftarKas' => AkunKas::aktif()->orderByDesc('utama')->get(),

            // Omzet setahun berjalan, untuk memantau jarak ke dua batas yang
            // penting: pembebasan Rp500 juta dan kewajiban PKP Rp4,8 miliar.
            'omzetTahunIni' => $this->pajak->peredaranBruto("{$tahun}-01-01", now()->toDateString()),
        ]);
    }

    public function hitung(Request $request)
    {
        $data = $request->validate([
            'periode_id' => ['required', 'exists:tenant.periode,id'],
        ], [], ['periode_id' => 'bulan pajak']);

        $pajak = $this->pajak->hitung(Periode::findOrFail($data['periode_id']));

        return back()->with('pesan',
            "PPh Final {$pajak->namaBulan()}: Rp ".rupiah($pajak->jumlah)
            .' dari peredaran bruto Rp '.rupiah($pajak->omzet_bruto)
            .((float) $pajak->omzet_dibebaskan > 0
                ? ' (Rp '.rupiah($pajak->omzet_dibebaskan).' dibebaskan menurut PP 55/2022 Pasal 60 ayat 2)'
                : '').'.');
    }

    public function jurnalkan(PajakFinal $pajak)
    {
        $this->pajak->jurnalkan($pajak);

        return back()->with('pesan', "PPh Final {$pajak->namaBulan()} dibukukan sebagai beban dan utang pajak.");
    }

    public function setor(Request $request, PajakFinal $pajak)
    {
        $data = $request->validate([
            'tanggal_setor' => ['required', 'date'],
            'akun_kas_id' => ['required', 'exists:tenant.akun_kas,id'],
            'ntpn' => ['nullable', 'string', 'max:40'],
        ], [], [
            'tanggal_setor' => 'tanggal setor',
            'akun_kas_id' => 'dibayar dari',
            'ntpn' => 'NTPN',
        ]);

        $this->pajak->setor($pajak, $data['tanggal_setor'], (int) $data['akun_kas_id'], $data['ntpn'] ?? null);

        return back()->with('pesan', "Setoran PPh Final {$pajak->namaBulan()} tercatat.");
    }
}
