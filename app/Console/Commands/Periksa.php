<?php

namespace App\Console\Commands;

use App\Models\Barang;
use App\Models\Pembelian;
use App\Models\Pengaturan;
use App\Models\Penjualan;
use App\Models\Usaha;
use App\Services\BukuBesarService;
use App\Services\LaporanService;
use App\Services\PersediaanService;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Console\Command;

/**
 * Memeriksa kesehatan pembukuan.
 *
 * Enam pemeriksaan yang semuanya membandingkan dua angka yang seharusnya sama,
 * dihitung lewat jalan yang berbeda. Selisih pada salah satunya berarti ada
 * yang menulis ke basis data tanpa melewati service — lewat SQL langsung, lewat
 * impor yang keliru, atau lewat kode baru yang membuat jurnalnya sendiri.
 *
 * Jalankan setelah impor data, setelah menaikkan versi baru, dan sebelum
 * menyerahkan laporan kepada siapa pun.
 */
class Periksa extends Command
{
    protected $signature = 'rapikas:periksa {slug? : Hanya usaha tertentu} {--per= : Tanggal acuan, bawaan hari ini}';

    protected $description = 'Memeriksa keseimbangan buku besar dan kecocokan saldo antar modul';

    public function handle(PengelolaUsaha $pengelola): int
    {
        $per = $this->option('per') ?: now()->toDateString();

        $daftar = Usaha::whereNotNull('disiapkan_at')
            ->when($this->argument('slug'), fn ($q, $s) => $q->where('slug', $s))
            ->orderBy('nama')
            ->get();

        if ($daftar->isEmpty()) {
            $this->warn('Tidak ada usaha yang bisa diperiksa.');

            return self::SUCCESS;
        }

        $adaMasalah = false;

        foreach ($daftar as $usaha) {
            $this->newLine();
            $this->line("<options=bold>{$usaha->nama}</> <fg=gray>({$usaha->basis_data})</>");

            $temuan = $pengelola->sementara($usaha, fn () => $this->periksaSatu($per));

            foreach ($temuan as $t) {
                if ($t['selisih'] == 0.0) {
                    $this->line("  <fg=green>cocok</>   {$t['nama']}");
                } else {
                    $adaMasalah = true;
                    $this->line("  <fg=red>SELISIH</> {$t['nama']}: Rp ".rupiah($t['selisih']));
                    $this->line("          <fg=gray>{$t['petunjuk']}</>");
                }
            }
        }

        $this->newLine();

        if ($adaMasalah) {
            $this->error('Ada selisih yang perlu ditelusuri. Jangan menyerahkan laporan sebelum ini beres.');

            return self::FAILURE;
        }

        $this->info('Seluruh pemeriksaan cocok.');

        return self::SUCCESS;
    }

    /** @return array<int,array{nama:string,selisih:float,petunjuk:string}> */
    private function periksaSatu(string $per): array
    {
        $bukuBesar = app(BukuBesarService::class);
        $laporan = app(LaporanService::class);

        $posisi = $laporan->posisiKeuangan($per);

        return [
            [
                'nama' => 'Buku besar seimbang (jumlah debit = jumlah kredit)',
                'selisih' => $bukuBesar->selisihBukuBesar($per),
                'petunjuk' => 'Ada jurnal yang tersimpan tanpa melewati JurnalService.',
            ],
            [
                'nama' => 'Neraca seimbang (aset = kewajiban + ekuitas + laba berjalan)',
                'selisih' => $posisi['selisih'],
                'petunjuk' => 'Periksa akun yang kelompok atau saldo normalnya keliru.',
            ],
            [
                'nama' => 'Persediaan: kartu stok = saldo akun persediaan',
                'selisih' => $this->selisihPersediaan($bukuBesar, $per),
                'petunjuk' => 'Jalankan rapikas:hitung-ulang-stok, lalu periksa jurnal persediaan yang dibuat manual.',
            ],
            [
                'nama' => 'Piutang: sisa faktur penjualan = saldo akun piutang',
                'selisih' => $this->selisihPiutang($bukuBesar, $per),
                'petunjuk' => 'Biasanya karena piutang dijurnal manual, atau pembayaran tidak dialokasikan ke fakturnya.',
            ],
            [
                'nama' => 'Utang: sisa tagihan pembelian = saldo akun utang',
                'selisih' => $this->selisihUtang($bukuBesar, $per),
                'petunjuk' => 'Biasanya karena utang dijurnal manual di luar modul pembelian.',
            ],
            [
                'nama' => 'Persediaan tidak bersaldo negatif',
                'selisih' => round((float) Barang::berstok()->where('stok', '<', 0)->sum('stok'), 2),
                'petunjuk' => 'Ada barang yang terjual sebelum pembeliannya dicatat. Periksa urutan tanggalnya.',
            ],
        ];
    }

    private function selisihPersediaan(BukuBesarService $bukuBesar, string $per): float
    {
        try {
            $akun = Pengaturan::akun('akun_persediaan');
        } catch (\Throwable) {
            return 0.0;
        }

        $menurutKartu = app(PersediaanService::class)->nilaiPersediaan($per);
        $menurutBuku = $bukuBesar->saldo($akun->id, $per);

        return round($menurutKartu - $menurutBuku, 2);
    }

    private function selisihPiutang(BukuBesarService $bukuBesar, string $per): float
    {
        try {
            $akun = Pengaturan::akun('akun_piutang');
        } catch (\Throwable) {
            return 0.0;
        }

        $menurutFaktur = round((float) Penjualan::diposting()
            ->where('cara_bayar', Penjualan::KREDIT)
            ->whereDate('tanggal', '<=', $per)
            ->selectRaw('COALESCE(SUM(total - diretur - terbayar),0) as s')
            ->value('s'), 2);

        return round($menurutFaktur - $bukuBesar->saldo($akun->id, $per), 2);
    }

    private function selisihUtang(BukuBesarService $bukuBesar, string $per): float
    {
        try {
            $akun = Pengaturan::akun('akun_utang');
        } catch (\Throwable) {
            return 0.0;
        }

        $menurutTagihan = round((float) Pembelian::diposting()
            ->where('cara_bayar', Pembelian::KREDIT)
            ->whereDate('tanggal', '<=', $per)
            ->selectRaw('COALESCE(SUM(total - diretur - terbayar),0) as s')
            ->value('s'), 2);

        return round($menurutTagihan - $bukuBesar->saldo($akun->id, $per), 2);
    }
}
