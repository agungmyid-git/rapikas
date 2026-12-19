<?php

namespace App\Http\Controllers;

use App\Models\Periode;
use App\Models\TahunBuku;
use App\Services\TutupBukuService;
use Illuminate\Http\Request;

/** Menutup dan membuka periode, serta menutup tahun buku. */
class PeriodeController extends Controller
{
    public function __construct(private TutupBukuService $tutupBuku) {}

    public function index()
    {
        return view('periode.index', [
            'tahun' => TahunBuku::with('periode')->orderByDesc('nama')->get(),
        ]);
    }

    public function tutup(Periode $periode)
    {
        $this->tutupBuku->tutupPeriode($periode);

        return back()->with('pesan', "Periode {$periode->nama} ditutup. Transaksi bertanggal di dalamnya terkunci.");
    }

    public function buka(Request $request, Periode $periode)
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:200'],
        ], [], ['alasan' => 'alasan membuka kembali']);

        $this->tutupBuku->bukaPeriode($periode, $data['alasan']);

        return back()->with('pesan', "Periode {$periode->nama} dibuka kembali. Perubahannya tercatat di jejak aktivitas.");
    }

    public function tambahTahun(Request $request)
    {
        $data = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
        ], [], ['tahun' => 'tahun buku']);

        $tb = $this->tutupBuku->bukaTahun((int) $data['tahun']);

        return back()->with('pesan', "Tahun buku {$tb->nama} dibuka beserta dua belas periodenya.");
    }
}
