<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Jurnal;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Models\TahunBuku;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Penyusun laporan keuangan menurut SAK EMKM.
 *
 * SAK EMKM paragraf 3.9 mewajibkan tiga laporan: Laporan Posisi Keuangan,
 * Laporan Laba Rugi, dan Catatan atas Laporan Keuangan. Laporan arus kas dan
 * laporan perubahan ekuitas tidak diwajibkan — itulah keringanan pokok SAK EMKM
 * dibanding SAK EP. RapiKas tetap menyediakan arus kas, sebab bagi UMKM
 * pertanyaan "uangnya ke mana" hampir selalu lebih mendesak daripada "berapa
 * labanya", tetapi ia disajikan sebagai laporan pendukung, bukan laporan wajib.
 *
 * Satu hal yang menentukan kebenaran seluruh kelas ini: laba tahun berjalan
 * belum ada di akun mana pun sampai tahun buku ditutup. Karena itu Laporan
 * Posisi Keuangan harus menambahkannya sendiri ke bagian ekuitas. Melupakan hal
 * ini membuat neraca selalu timpang persis sebesar laba berjalan — kesalahan
 * yang tampak seperti kesalahan pembukuan padahal kesalahan penyajian.
 */
class LaporanService
{
    public function __construct(private BukuBesarService $bukuBesar) {}

    /**
     * Laporan Posisi Keuangan pada suatu tanggal.
     *
     * @return array{
     *     tanggal:string, aset_lancar:Collection, aset_tetap:Collection,
     *     kewajiban_pendek:Collection, kewajiban_panjang:Collection,
     *     ekuitas:Collection, total_aset:float, total_kewajiban:float,
     *     total_ekuitas:float, laba_berjalan:float, selisih:float
     * }
     */
    public function posisiKeuangan(string $tanggal): array
    {
        $bagian = fn (string $sub) => $this->barisAkun($sub, $tanggal);

        $asetLancar = $bagian('aset_lancar');
        $asetTetap = $bagian('aset_tetap');
        $kewajibanPendek = $bagian('kewajiban_pendek');
        $kewajibanPanjang = $bagian('kewajiban_panjang');
        $ekuitas = $bagian('ekuitas');

        // Akun Ikhtisar Laba Rugi hanya hidup selama proses tutup buku; di
        // luar itu saldonya nol dan menampilkannya hanya membingungkan.
        $ekuitas = $ekuitas->reject(fn ($b) => $b->akun->kode === '3-1401' && $b->saldo == 0.0)->values();

        $laba = $this->labaBerjalan($tanggal);

        $totalAset = round($asetLancar->sum('saldo') + $asetTetap->sum('saldo'), 2);
        $totalKewajiban = round($kewajibanPendek->sum('saldo') + $kewajibanPanjang->sum('saldo'), 2);
        $totalEkuitas = round($ekuitas->sum('saldo') + $laba, 2);

        return [
            'tanggal' => $tanggal,
            'aset_lancar' => $asetLancar,
            'aset_tetap' => $asetTetap,
            'kewajiban_pendek' => $kewajibanPendek,
            'kewajiban_panjang' => $kewajibanPanjang,
            'ekuitas' => $ekuitas,
            'total_aset_lancar' => round($asetLancar->sum('saldo'), 2),
            'total_aset_tetap' => round($asetTetap->sum('saldo'), 2),
            'total_kewajiban_pendek' => round($kewajibanPendek->sum('saldo'), 2),
            'total_kewajiban_panjang' => round($kewajibanPanjang->sum('saldo'), 2),
            'total_aset' => $totalAset,
            'total_kewajiban' => $totalKewajiban,
            'total_ekuitas' => $totalEkuitas,
            'laba_berjalan' => $laba,

            // Nol pada pembukuan yang sehat. Bila tidak nol, ada jurnal yang
            // lolos tanpa melewati JurnalService, atau data diubah lewat SQL.
            // Ditampilkan sebagai peringatan, bukan disembunyikan.
            'selisih' => round($totalAset - ($totalKewajiban + $totalEkuitas), 2),
        ];
    }

    /**
     * Laporan Laba Rugi untuk suatu rentang.
     *
     * Susunannya bertingkat karena itulah yang berguna bagi pemilik usaha:
     * laba kotor menjawab "cukupkah margin dagangnya", laba usaha menjawab
     * "cukupkah setelah biaya operasional", dan laba bersih menjawab "berapa
     * yang benar-benar tersisa".
     */
    public function labaRugi(string $dari, string $sampai): array
    {
        $bagian = fn (string|array $kelompok) => $this->barisKelompok($kelompok, $dari, $sampai);

        $pendapatan = $bagian('pendapatan');
        $bebanPokok = $bagian('beban_pokok');
        $beban = $bagian('beban');
        $lain = $bagian(['pendapatan_lain', 'beban_lain']);
        $pajak = $bagian('pajak');

        $penjualanBersih = round($pendapatan->sum('saldo'), 2);
        $totalHpp = round($bebanPokok->sum('saldo'), 2);
        $labaKotor = round($penjualanBersih - $totalHpp, 2);

        $totalBeban = round($beban->sum('saldo'), 2);
        $labaUsaha = round($labaKotor - $totalBeban, 2);

        // Pendapatan lain bersaldo normal kredit dan beban lain bersaldo normal
        // debit; keduanya sudah bertanda menurut sisinya masing-masing, jadi
        // pendapatan ditambahkan dan beban dikurangkan lewat satu penjumlahan.
        $totalLain = round(
            $lain->filter(fn ($b) => $b->akun->kelompok === 'pendapatan_lain')->sum('saldo')
            - $lain->filter(fn ($b) => $b->akun->kelompok === 'beban_lain')->sum('saldo'),
            2
        );

        $sebelumPajak = round($labaUsaha + $totalLain, 2);
        $totalPajak = round($pajak->sum('saldo'), 2);

        return [
            'dari' => $dari,
            'sampai' => $sampai,
            'pendapatan' => $pendapatan,
            'beban_pokok' => $bebanPokok,
            'beban' => $beban,
            'lain' => $lain,
            'pajak' => $pajak,
            'penjualan_bersih' => $penjualanBersih,
            'total_hpp' => $totalHpp,
            'laba_kotor' => $labaKotor,
            'total_beban' => $totalBeban,
            'laba_usaha' => $labaUsaha,
            'total_lain' => $totalLain,
            'laba_sebelum_pajak' => $sebelumPajak,
            'total_pajak' => $totalPajak,
            'laba_bersih' => round($sebelumPajak - $totalPajak, 2),

            // Margin dipakai di dasbor dan di catatan; dihitung di sini supaya
            // rumusnya cuma ada di satu tempat.
            'margin_kotor' => $penjualanBersih > 0 ? round($labaKotor / $penjualanBersih * 100, 1) : null,
            'margin_bersih' => $penjualanBersih > 0 ? round(($sebelumPajak - $totalPajak) / $penjualanBersih * 100, 1) : null,
        ];
    }

    /**
     * Laba bersih sejak awal tahun buku sampai suatu tanggal.
     *
     * Inilah angka yang harus ditambahkan ke ekuitas pada Laporan Posisi
     * Keuangan selama tahun buku belum ditutup.
     */
    public function labaBerjalan(string $sampai): float
    {
        $tahun = TahunBuku::untukTanggal($sampai);

        if (! $tahun) {
            return 0.0;
        }

        $dari = $tahun->tanggal_mulai->toDateString();

        $pendapatan = $this->bukuBesar->totalKelompok(['pendapatan', 'pendapatan_lain'], $sampai, $dari);
        $beban = $this->bukuBesar->totalKelompok(['beban_pokok', 'beban', 'beban_lain', 'pajak'], $sampai, $dari);

        return round($pendapatan - $beban, 2);
    }

    /**
     * Laporan arus kas, disusun langsung dari mutasi akun kas.
     *
     * Metode langsung dipilih, bukan tidak langsung. Metode tidak langsung
     * bermula dari laba lalu menyesuaikannya dengan perubahan modal kerja —
     * benar secara teknis, tetapi hampir mustahil dijelaskan kepada pemilik
     * warung. Metode langsung menjawab pertanyaannya apa adanya: uang masuk
     * dari mana, keluar ke mana.
     */
    public function arusKas(string $dari, string $sampai): array
    {
        $kasIds = AkunKas::pluck('akun_id')->all();

        if ($kasIds === []) {
            return ['dari' => $dari, 'sampai' => $sampai, 'saldo_awal' => 0.0, 'masuk' => collect(), 'keluar' => collect(), 'total_masuk' => 0.0, 'total_keluar' => 0.0, 'saldo_akhir' => 0.0];
        }

        $awal = round(array_sum($this->bukuBesar->saldoBanyak(
            $kasIds,
            Carbon::parse($dari)->subDay()->toDateString()
        )), 2);

        /*
         * Untuk tiap mutasi kas, lawan transaksinya dicari di baris lain pada
         * jurnal yang sama. Jurnal kas selalu berpasangan dua sisi, sehingga
         * akun lawannya cukup dikelompokkan tanpa perlu tabel tambahan.
         *
         * Mutasi antar tempat uang tidak dihitung: keduanya sama-sama kas, dan
         * memindahkan uang dari laci ke bank bukan arus kas masuk maupun keluar.
         */
        $mutasi = DB::connection('tenant')->table('jurnal_baris as k')
            ->join('jurnal as j', 'j.id', '=', 'k.jurnal_id')
            ->join('jurnal_baris as l', function ($join) {
                $join->on('l.jurnal_id', '=', 'k.jurnal_id')->on('l.id', '!=', 'k.id');
            })
            ->join('akun as a', 'a.id', '=', 'l.akun_id')
            ->whereIn('k.akun_id', $kasIds)
            ->whereNotIn('l.akun_id', $kasIds)
            ->where('j.status', Jurnal::DIPOSTING)
            ->whereBetween('j.tanggal', [$dari, $sampai])
            ->groupBy('a.id', 'a.kode', 'a.nama', 'a.kelompok')
            ->selectRaw('a.id, a.kode, a.nama, a.kelompok,
                COALESCE(SUM(k.debit),0) as masuk, COALESCE(SUM(k.kredit),0) as keluar')
            ->get();

        $masuk = $mutasi->filter(fn ($m) => (float) $m->masuk > 0)
            ->map(fn ($m) => (object) ['kode' => $m->kode, 'nama' => $m->nama, 'kelompok' => $m->kelompok, 'jumlah' => round((float) $m->masuk, 2)])
            ->sortBy('kode')->values();

        $keluar = $mutasi->filter(fn ($m) => (float) $m->keluar > 0)
            ->map(fn ($m) => (object) ['kode' => $m->kode, 'nama' => $m->nama, 'kelompok' => $m->kelompok, 'jumlah' => round((float) $m->keluar, 2)])
            ->sortBy('kode')->values();

        $totalMasuk = round($masuk->sum('jumlah'), 2);
        $totalKeluar = round($keluar->sum('jumlah'), 2);

        return [
            'dari' => $dari,
            'sampai' => $sampai,
            'saldo_awal' => $awal,
            'masuk' => $masuk,
            'keluar' => $keluar,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
            'saldo_akhir' => round($awal + $totalMasuk - $totalKeluar, 2),
        ];
    }

    /**
     * Umur piutang atau utang pada suatu tanggal.
     *
     * Kelompok umurnya mengikuti kelaziman penagihan di Indonesia: belum jatuh
     * tempo, lalu 1–30, 31–60, 61–90, dan di atas 90 hari.
     */
    public function umur(string $jenis, string $per): array
    {
        $model = $jenis === 'piutang' ? Penjualan::class : Pembelian::class;

        $dokumen = $model::query()
            ->with('kontak')
            ->diposting()
            ->where('cara_bayar', 'kredit')
            ->whereDate('tanggal', '<=', $per)
            ->whereRaw('total - diretur > terbayar')
            ->orderBy('tanggal')
            ->get();

        $ember = ['belum' => 0.0, '1_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'di_atas_90' => 0.0];
        $baris = [];

        foreach ($dokumen as $d) {
            $sisa = $d->sisa();

            if ($sisa <= 0) {
                continue;
            }

            $lewat = $d->jatuh_tempo
                ? (int) Carbon::parse($per)->diffInDays($d->jatuh_tempo, absolute: false) * -1
                : (int) Carbon::parse($d->tanggal)->diffInDays(Carbon::parse($per));

            $kolom = match (true) {
                $lewat <= 0 => 'belum',
                $lewat <= 30 => '1_30',
                $lewat <= 60 => '31_60',
                $lewat <= 90 => '61_90',
                default => 'di_atas_90',
            };

            $ember[$kolom] = round($ember[$kolom] + $sisa, 2);

            $baris[] = (object) [
                'dokumen' => $d,
                'kontak' => $d->kontak?->nama ?? '-',
                'sisa' => $sisa,
                'lewat_hari' => max(0, $lewat),
                'kolom' => $kolom,
            ];
        }

        return [
            'per' => $per,
            'jenis' => $jenis,
            'baris' => collect($baris),
            'ember' => $ember,
            'total' => round(array_sum($ember), 2),
        ];
    }

    /**
     * Laba per barang dalam suatu rentang.
     *
     * Angka ini yang paling sering mengubah keputusan pemilik usaha: barang
     * yang paling laku belum tentu barang yang paling menguntungkan.
     */
    public function labaPerBarang(string $dari, string $sampai): Collection
    {
        return collect(DB::connection('tenant')->table('penjualan_baris as b')
            ->join('penjualan as p', 'p.id', '=', 'b.penjualan_id')
            ->join('barang as g', 'g.id', '=', 'b.barang_id')
            ->where('p.status', Penjualan::DIPOSTING)
            ->whereBetween('p.tanggal', [$dari, $sampai])
            ->groupBy('g.id', 'g.kode', 'g.nama', 'g.satuan')
            ->selectRaw('g.kode, g.nama, g.satuan,
                COALESCE(SUM(b.qty),0) as qty,
                COALESCE(SUM(b.jumlah),0) as penjualan,
                COALESCE(SUM(b.hpp_total),0) as hpp')
            ->get())
            ->map(function ($r) {
                $r->laba = round((float) $r->penjualan - (float) $r->hpp, 2);
                $r->margin = (float) $r->penjualan > 0 ? round($r->laba / (float) $r->penjualan * 100, 1) : null;

                return $r;
            })
            ->sortByDesc('laba')
            ->values();
    }

    /**
     * Angka-angka ringkas untuk dasbor.
     *
     * Sengaja sedikit. Dasbor yang memuat dua puluh angka tidak dibaca sama
     * sekali; yang memuat enam angka dibaca setiap pagi.
     */
    public function ringkasan(string $dari, string $sampai): array
    {
        $labaRugi = $this->labaRugi($dari, $sampai);
        $kasIds = AkunKas::pluck('akun_id')->all();

        return [
            'saldo_kas' => round(array_sum($this->bukuBesar->saldoBanyak($kasIds, $sampai)), 2),
            'penjualan' => $labaRugi['penjualan_bersih'],
            'laba_kotor' => $labaRugi['laba_kotor'],
            'laba_bersih' => $labaRugi['laba_bersih'],
            'piutang' => round((float) Penjualan::belumLunas()->selectRaw('COALESCE(SUM(total - diretur - terbayar),0) as s')->value('s'), 2),
            'utang' => round((float) Pembelian::belumLunas()->selectRaw('COALESCE(SUM(total - diretur - terbayar),0) as s')->value('s'), 2),
            'piutang_jatuh_tempo' => round((float) Penjualan::jatuhTempo($sampai)->selectRaw('COALESCE(SUM(total - diretur - terbayar),0) as s')->value('s'), 2),
            'nilai_persediaan' => round((float) Barang::berstok()->sum('nilai_persediaan'), 2),
        ];
    }

    // ---------------------------------------------------------------- privat

    /** Baris akun satu subkelompok neraca, tanpa akun yang bersaldo nol. */
    private function barisAkun(string $sub, string $sampai): Collection
    {
        $akun = Akun::detail()->where('sub_kelompok', $sub)->orderBy('kode')->get();
        $saldo = $this->bukuBesar->saldoBanyak($akun->pluck('id')->all(), $sampai);

        return $akun->map(fn (Akun $a) => (object) [
            'akun' => $a,
            'saldo' => $a->nilaiLaporan($saldo[$a->id] ?? 0.0),
        ])->filter(fn ($b) => $b->saldo != 0.0)->values();
    }

    /**
     * Baris akun satu kelompok laba rugi untuk suatu rentang.
     *
     * Berbeda dari neraca, saldonya dihitung hanya dari mutasi di dalam rentang
     * — bukan sejak awal pembukuan. Pendapatan bulan Agustus adalah pendapatan
     * yang terjadi pada Agustus saja.
     */
    private function barisKelompok(string|array $kelompok, string $dari, string $sampai): Collection
    {
        $akun = Akun::detail()->kelompok($kelompok)->orderBy('kode')->get();
        $saldo = $this->bukuBesar->saldoBanyak($akun->pluck('id')->all(), $sampai, $dari);

        return $akun->map(fn (Akun $a) => (object) [
            'akun' => $a,
            'saldo' => $a->nilaiLaporan($saldo[$a->id] ?? 0.0),
        ])->filter(fn ($b) => $b->saldo != 0.0)->values();
    }
}
