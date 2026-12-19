<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\TahunBuku;
use App\Services\BukuBesarService;
use App\Services\CalkService;
use App\Services\LaporanService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Seluruh laporan keuangan.
 *
 * Tiga di antaranya wajib menurut SAK EMKM paragraf 3.9 — Posisi Keuangan,
 * Laba Rugi, dan Catatan atas Laporan Keuangan. Sisanya laporan pendukung yang
 * dipakai untuk mengelola usaha sehari-hari, bukan untuk diserahkan.
 *
 * Semua laporan menerima rentang tanggal lewat kueri, dan semuanya siap cetak:
 * kelas "tanpa-cetak" menyembunyikan menu dan penyaring saat dicetak, sehingga
 * tidak perlu tampilan cetak yang terpisah dan bisa ketinggalan diperbarui.
 */
class LaporanController extends Controller
{
    public function __construct(
        private LaporanService $laporan,
        private BukuBesarService $bukuBesar,
        private CalkService $calk,
    ) {}

    public function posisi(Request $request)
    {
        $per = $this->tanggal($request, 'per', now()->endOfMonth());

        return view('laporan.posisi', [
            'per' => $per,
            'data' => $this->laporan->posisiKeuangan($per),
        ]);
    }

    public function labaRugi(Request $request)
    {
        [$dari, $sampai] = $this->rentang($request);

        return view('laporan.laba-rugi', [
            'dari' => $dari,
            'sampai' => $sampai,
            'data' => $this->laporan->labaRugi($dari, $sampai),

            // Periode sebelumnya yang sama panjang, untuk penyanding. Laporan
            // laba rugi satu kolom sulit dinilai: Rp 3 juta itu bagus atau
            // buruk hanya bisa dijawab dengan membandingkannya.
            'banding' => $this->laporan->labaRugi(
                Carbon::parse($dari)->subMonthNoOverflow()->toDateString(),
                Carbon::parse($sampai)->subMonthNoOverflow()->toDateString(),
            ),
        ]);
    }

    /**
     * Catatan atas Laporan Keuangan.
     *
     * Rentangnya bawaan setahun buku berjalan, bukan sebulan seperti laporan
     * lain: CALK menyertai laporan keuangan tahunan, dan rincian sebulan tidak
     * berarti apa-apa bagi pembacanya.
     */
    public function calk(Request $request)
    {
        $tahun = TahunBuku::aktif();

        $dari = $this->tanggal($request, 'dari', $tahun?->tanggal_mulai ?? now()->startOfYear());
        $sampai = $this->tanggal($request, 'sampai', $tahun?->tanggal_selesai ?? now()->endOfYear());

        return view('laporan.calk', [
            'dari' => $dari,
            'sampai' => $sampai,
            'data' => $this->calk->susun($dari, $sampai),
        ]);
    }

    public function arusKas(Request $request)
    {
        [$dari, $sampai] = $this->rentang($request);

        return view('laporan.arus-kas', [
            'dari' => $dari,
            'sampai' => $sampai,
            'data' => $this->laporan->arusKas($dari, $sampai),
        ]);
    }

    public function umur(Request $request)
    {
        $jenis = $request->string('jenis')->toString() === 'utang' ? 'utang' : 'piutang';
        $per = $this->tanggal($request, 'per', now());

        return view('laporan.umur', [
            'jenis' => $jenis,
            'per' => $per,
            'data' => $this->laporan->umur($jenis, $per),
        ]);
    }

    public function labaBarang(Request $request)
    {
        [$dari, $sampai] = $this->rentang($request);

        return view('laporan.laba-barang', [
            'dari' => $dari,
            'sampai' => $sampai,
            'baris' => $this->laporan->labaPerBarang($dari, $sampai),
        ]);
    }

    public function neracaSaldo(Request $request)
    {
        [$dari, $sampai] = $this->rentang($request);

        return view('laporan.neraca-saldo', [
            'dari' => $dari,
            'sampai' => $sampai,
            'baris' => $this->bukuBesar->neracaSaldo($dari, $sampai),
        ]);
    }

    public function bukuBesar(Request $request)
    {
        [$dari, $sampai] = $this->rentang($request);

        $akun = Akun::detail()->orderBy('kode')->get();
        $pilihan = $request->integer('akun') ?: $akun->first()?->id;

        return view('laporan.buku-besar', [
            'dari' => $dari,
            'sampai' => $sampai,
            'daftarAkun' => $akun,
            'akunId' => $pilihan,
            'data' => $pilihan ? $this->bukuBesar->bukuBesar($pilihan, $dari, $sampai) : null,
        ]);
    }

    // ---------------------------------------------------------------- privat

    /**
     * Rentang tanggal dari kueri, bawaannya bulan berjalan.
     *
     * Bawaan bulan berjalan dipilih karena itulah yang paling sering dilihat.
     * Bawaan setahun akan membuat halaman pertama selalu memuat data yang jauh
     * lebih banyak daripada yang dicari orang.
     *
     * @return array{0:string,1:string}
     */
    private function rentang(Request $request): array
    {
        $dari = $this->tanggal($request, 'dari', now()->startOfMonth());
        $sampai = $this->tanggal($request, 'sampai', now()->endOfMonth());

        // Rentang terbalik hampir selalu salah isi, bukan permintaan sungguhan.
        // Ditukar diam-diam lebih menolong daripada menolak dengan pesan galat.
        return $dari <= $sampai ? [$dari, $sampai] : [$sampai, $dari];
    }

    private function tanggal(Request $request, string $kunci, Carbon $bawaan): string
    {
        try {
            return $request->filled($kunci)
                ? Carbon::parse($request->string($kunci)->toString())->toDateString()
                : $bawaan->toDateString();
        } catch (\Throwable) {
            return $bawaan->toDateString();
        }
    }
}
