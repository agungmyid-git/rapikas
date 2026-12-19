<?php

namespace App\Http\Controllers;

use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Penjualan;
use App\Models\TahunBuku;
use App\Services\BukuBesarService;
use App\Services\LaporanService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Halaman pertama yang dilihat pemilik usaha tiap pagi.
 *
 * Isinya dibatasi pada yang benar-benar mengubah keputusan hari itu: berapa
 * uang yang ada, berapa yang belum ditagih, apa yang hampir habis. Angka
 * lainnya ada di laporan, dan memang di situ tempatnya.
 */
class DasborController extends Controller
{
    public function __invoke(Request $request, LaporanService $laporan, BukuBesarService $bukuBesar)
    {
        $sampai = $request->date('sampai')?->toDateString() ?? now()->toDateString();
        $bulan = Carbon::parse($sampai);

        $dari = $bulan->copy()->startOfMonth()->toDateString();

        $ringkasan = $laporan->ringkasan($dari, $sampai);

        // Perbandingan dengan bulan sebelumnya. Angka tunggal tidak berarti
        // apa-apa; yang memberi makna adalah arahnya.
        $bulanLalu = $laporan->labaRugi(
            $bulan->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            $bulan->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
        );

        $kas = AkunKas::aktif()->with('akun')->orderByDesc('utama')->get();
        $saldoKas = $bukuBesar->saldoBanyak($kas->pluck('akun_id')->all(), $sampai);

        return view('dasbor', [
            'sampai' => $sampai,
            'dari' => $dari,
            'ringkasan' => $ringkasan,
            'penjualanBulanLalu' => $bulanLalu['penjualan_bersih'],
            'labaBulanLalu' => $bulanLalu['laba_bersih'],
            'kas' => $kas,
            'saldoKas' => $saldoKas,
            'tahunBuku' => TahunBuku::aktif(),

            'jatuhTempo' => Penjualan::jatuhTempo($sampai)->with('kontak')
                ->orderBy('jatuh_tempo')->limit(8)->get(),

            'stokMenipis' => Barang::menipis()->aktif()->orderBy('nama')->limit(8)->get(),

            'terbaru' => Penjualan::diposting()->with('kontak')
                ->orderByDesc('tanggal')->orderByDesc('id')->limit(8)->get(),
        ]);
    }
}
