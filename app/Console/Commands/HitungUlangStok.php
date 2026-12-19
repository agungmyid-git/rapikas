<?php

namespace App\Console\Commands;

use App\Models\Barang;
use App\Models\Usaha;
use App\Services\PersediaanService;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Console\Command;

/**
 * Menyusun ulang kartu stok dari baris pertama.
 *
 * Rata-rata bergerak bersifat berurutan, sehingga satu baris yang dihapus atau
 * disisipkan di tengah membuat seluruh baris sesudahnya membawa saldo yang
 * salah. Perintah ini menghitungnya kembali dari awal.
 *
 * Hasilnya selalu sama untuk data yang sama — itulah gunanya: bila angka stok
 * di layar meragukan, ia bisa dibangkitkan ulang lalu dibandingkan dengan yang
 * sebelumnya tersimpan.
 */
class HitungUlangStok extends Command
{
    protected $signature = 'rapikas:hitung-ulang-stok {slug? : Hanya usaha tertentu} {--barang= : Kode barang tertentu}';

    protected $description = 'Menyusun ulang kartu stok dan harga pokok rata-rata dari awal';

    public function handle(PengelolaUsaha $pengelola, PersediaanService $persediaan): int
    {
        $daftar = Usaha::whereNotNull('disiapkan_at')
            ->when($this->argument('slug'), fn ($q, $s) => $q->where('slug', $s))
            ->orderBy('nama')->get();

        if ($daftar->isEmpty()) {
            $this->warn('Tidak ada usaha yang bisa dihitung ulang.');

            return self::SUCCESS;
        }

        foreach ($daftar as $usaha) {
            $this->newLine();
            $this->line("<options=bold>{$usaha->nama}</>");

            $pengelola->sementara($usaha, function () use ($persediaan) {
                $barang = Barang::berstok()
                    ->when($this->option('barang'), fn ($q, $kode) => $q->where('kode', $kode))
                    ->orderBy('kode')->get();

                foreach ($barang as $b) {
                    $stokLama = (float) $b->stok;
                    $nilaiLama = (float) $b->nilai_persediaan;

                    $persediaan->hitungUlang($b);
                    $b->refresh();

                    $bedaStok = round((float) $b->stok - $stokLama, 4);
                    $bedaNilai = round((float) $b->nilai_persediaan - $nilaiLama, 2);

                    if ($bedaStok == 0.0 && $bedaNilai == 0.0) {
                        $this->line("  <fg=gray>tetap</>  {$b->kode} {$b->nama}");
                    } else {
                        $this->line(
                            "  <fg=yellow>BERUBAH</> {$b->kode} {$b->nama}: "
                            .'stok '.qty($stokLama).' -> '.qty($b->stok).', '
                            .'nilai Rp '.rupiah($nilaiLama).' -> Rp '.rupiah($b->nilai_persediaan)
                        );
                    }
                }
            });
        }

        $this->newLine();
        $this->info('Selesai. Jalankan rapikas:periksa untuk memastikan nilai persediaan cocok dengan buku besar.');

        return self::SUCCESS;
    }
}
