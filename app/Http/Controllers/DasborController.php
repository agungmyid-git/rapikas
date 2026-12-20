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
            'bulanan' => $this->bulanan($laporan, $bulan),
            'saldoHarian' => $this->saldoHarian($bukuBesar, $kas->pluck('akun_id')->all(), $bulan),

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

    /**
     * Penjualan, beban, dan laba enam bulan terakhir — bulan berjalan dihitung
     * sampai tanggal yang dilihat. Beban di sini termasuk harga pokok, supaya
     * selisih kedua kolom sama dengan laba usaha yang dirasakan pemilik.
     *
     * @return list<array{label:string,judul:string,penjualan:float,beban:float,laba:float}>
     */
    private function bulanan(LaporanService $laporan, Carbon $sampai): array
    {
        $hasil = [];

        for ($i = 5; $i >= 0; $i--) {
            $awal = $sampai->copy()->startOfMonth()->subMonthsNoOverflow($i);
            $akhir = $i === 0 ? $sampai->copy() : $awal->copy()->endOfMonth();
            $lr = $laporan->labaRugi($awal->toDateString(), $akhir->toDateString());

            $hasil[] = [
                'label' => mb_substr(nama_bulan($awal->month), 0, 3),
                'judul' => nama_bulan($awal->month).' '.$awal->year.($i === 0 ? ' (s.d. tgl '.$akhir->day.')' : ''),
                'penjualan' => (float) $lr['penjualan_bersih'],
                'beban' => round((float) $lr['total_hpp'] + (float) $lr['total_beban'], 2),
                'laba' => (float) $lr['laba_bersih'],
            ];
        }

        return $hasil;
    }

    /**
     * Saldo seluruh tempat uang di akhir tiap hari, 30 hari terakhir.
     *
     * @return list<array{tanggal:string,label:string,saldo:float}>
     */
    private function saldoHarian(BukuBesarService $bukuBesar, array $akunKas, Carbon $sampai): array
    {
        $awal = $sampai->copy()->subDays(29);
        $saldo = array_sum($bukuBesar->saldoBanyak($akunKas, $awal->copy()->subDay()->toDateString()));
        $mutasi = $bukuBesar->mutasiHarian($akunKas, $awal->toDateString(), $sampai->toDateString());

        $hasil = [];
        for ($h = $awal->copy(); $h->lte($sampai); $h->addDay()) {
            $saldo = round($saldo + ($mutasi[$h->toDateString()] ?? 0), 2);
            $hasil[] = ['tanggal' => $h->toDateString(), 'label' => $h->day.' '.mb_substr(nama_bulan($h->month), 0, 3), 'saldo' => $saldo];
        }

        return $hasil;
    }
}
