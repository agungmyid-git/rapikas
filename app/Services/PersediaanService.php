<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\KartuStok;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penjaga kartu stok dan harga pokok penjualan.
 *
 * Metodenya rata-rata bergerak: setiap kali barang masuk, harga pokok rata-rata
 * dihitung ulang dari seluruh saldo yang ada.
 *
 *     hpp_baru = (nilai_persediaan_lama + nilai_pembelian) / (qty_lama + qty_masuk)
 *
 * Setiap kali barang keluar, ia dinilai dengan rata-rata yang berlaku saat itu.
 * Rata-rata tidak berubah oleh pengeluaran — hanya oleh pemasukan.
 *
 * Karena rumus itu berurutan, urutan baris kartu stok menentukan hasilnya.
 * Mutasi selalu ditambahkan di ujung, tidak pernah disisipkan ke tengah. Bila
 * transaksi lama dibatalkan, kartu stok tidak dipotong melainkan disusun ulang
 * dari awal lewat hitungUlang() — itu satu-satunya cara membuat seluruh baris
 * sesudahnya tetap benar.
 */
class PersediaanService
{
    /**
     * Mencatat barang masuk dan memperbarui harga pokok rata-rata.
     *
     * @param  float  $nilai  Nilai perolehan seluruhnya, sudah termasuk ongkos
     *                        angkut dan dikurangi potongan pembelian.
     */
    public function masuk(
        Barang $barang,
        string|Carbon $tanggal,
        float $qty,
        float $nilai,
        string $jenis = 'pembelian',
        ?Model $sumber = null,
        ?string $keterangan = null,
    ): KartuStok {
        $this->pastikanBerstok($barang);

        if ($qty <= 0) {
            throw new GalatPembukuan("Kuantitas masuk untuk {$barang->nama} harus lebih besar dari nol.");
        }

        return DB::connection('tenant')->transaction(function () use ($barang, $tanggal, $qty, $nilai, $jenis, $sumber, $keterangan) {
            $barang = Barang::lockForUpdate()->findOrFail($barang->id);

            $saldoQty = round((float) $barang->stok + $qty, 4);
            $saldoNilai = round((float) $barang->nilai_persediaan + $nilai, 2);

            // Rata-rata baru dihitung dari saldo sesudah barang masuk. Kalau
            // saldo kuantitasnya nol atau negatif — bisa terjadi setelah
            // koreksi — rata-rata lama dipertahankan daripada membaginya
            // dengan nol.
            $rata = $saldoQty > 0 ? round($saldoNilai / $saldoQty, 4) : (float) $barang->hpp_rata2;

            $baris = KartuStok::create([
                'barang_id' => $barang->id,
                'tanggal' => $this->tanggal($tanggal),
                'jenis' => $jenis,
                'sumber_jenis' => $sumber ? class_basename($sumber) : null,
                'sumber_id' => $sumber?->getKey(),
                'keterangan' => $keterangan,
                'qty_masuk' => $qty,
                'harga_satuan' => $qty > 0 ? round($nilai / $qty, 4) : 0,
                'nilai_masuk' => $nilai,
                'saldo_qty' => $saldoQty,
                'saldo_nilai' => $saldoNilai,
                'hpp_rata2' => $rata,
            ]);

            $barang->forceFill([
                'stok' => $saldoQty,
                'nilai_persediaan' => $saldoNilai,
                'hpp_rata2' => $rata,
                'harga_beli_terakhir' => $qty > 0 ? round($nilai / $qty, 2) : $barang->harga_beli_terakhir,
            ])->save();

            return $baris;
        });
    }

    /**
     * Mencatat barang keluar dan mengembalikan harga pokoknya.
     *
     * @return array{qty:float,hpp_satuan:float,hpp_total:float,baris:KartuStok}
     */
    public function keluar(
        Barang $barang,
        string|Carbon $tanggal,
        float $qty,
        string $jenis = 'penjualan',
        ?Model $sumber = null,
        ?string $keterangan = null,
        bool $izinkanMinus = false,
    ): array {
        $this->pastikanBerstok($barang);

        if ($qty <= 0) {
            throw new GalatPembukuan("Kuantitas keluar untuk {$barang->nama} harus lebih besar dari nol.");
        }

        return DB::connection('tenant')->transaction(function () use ($barang, $tanggal, $qty, $jenis, $sumber, $keterangan, $izinkanMinus) {
            $barang = Barang::lockForUpdate()->findOrFail($barang->id);

            if (! $izinkanMinus && (float) $barang->stok < $qty) {
                throw new GalatPembukuan(
                    "Stok {$barang->nama} tidak mencukupi. Tersedia ".qty($barang->stok).' '.$barang->satuan
                    .', diminta '.qty($qty).' '.$barang->satuan.'.'
                );
            }

            $rata = (float) $barang->hpp_rata2;
            $hppTotal = round($qty * $rata, 2);

            $saldoQty = round((float) $barang->stok - $qty, 4);

            // Nilai persediaan dipaksa nol saat kuantitasnya habis. Tanpa itu,
            // sisa pembulatan beberapa rupiah akan tertinggal di neraca sebagai
            // persediaan yang barangnya sudah tidak ada.
            $saldoNilai = $saldoQty <= 0 ? 0.0 : round((float) $barang->nilai_persediaan - $hppTotal, 2);

            $baris = KartuStok::create([
                'barang_id' => $barang->id,
                'tanggal' => $this->tanggal($tanggal),
                'jenis' => $jenis,
                'sumber_jenis' => $sumber ? class_basename($sumber) : null,
                'sumber_id' => $sumber?->getKey(),
                'keterangan' => $keterangan,
                'qty_keluar' => $qty,
                'harga_satuan' => $rata,
                'nilai_keluar' => $hppTotal,
                'saldo_qty' => $saldoQty,
                'saldo_nilai' => $saldoNilai,
                'hpp_rata2' => $rata,
            ]);

            $barang->forceFill([
                'stok' => $saldoQty,
                'nilai_persediaan' => $saldoNilai,
            ])->save();

            return [
                'qty' => $qty,
                'hpp_satuan' => $rata,
                'hpp_total' => $hppTotal,
                'baris' => $baris,
            ];
        });
    }

    /**
     * Membatalkan mutasi sebuah dokumen.
     *
     * Barisnya dihapus, lalu kartu stok barang yang terpengaruh disusun ulang
     * dari awal. Menghapus baris di tengah tanpa menyusun ulang akan
     * meninggalkan seluruh baris sesudahnya membawa saldo yang salah.
     */
    public function batalkanUntuk(Model $sumber): void
    {
        DB::connection('tenant')->transaction(function () use ($sumber) {
            $jenis = class_basename($sumber);

            $barangIds = KartuStok::where('sumber_jenis', $jenis)
                ->where('sumber_id', $sumber->getKey())
                ->pluck('barang_id')
                ->unique();

            KartuStok::where('sumber_jenis', $jenis)
                ->where('sumber_id', $sumber->getKey())
                ->delete();

            foreach ($barangIds as $id) {
                $this->hitungUlang(Barang::findOrFail($id));
            }
        });
    }

    /**
     * Menyusun ulang seluruh kartu stok satu barang dari baris pertama.
     *
     * Dipakai setelah pembatalan, setelah impor data lama, dan oleh perintah
     * pemeriksaan. Hasilnya selalu sama untuk data yang sama — itulah gunanya:
     * bila angka di layar meragukan, ia bisa dibangkitkan ulang dan dibandingkan.
     */
    public function hitungUlang(Barang $barang): void
    {
        DB::connection('tenant')->transaction(function () use ($barang) {
            $qty = 0.0;
            $nilai = 0.0;
            $rata = 0.0;

            $baris = KartuStok::where('barang_id', $barang->id)
                ->orderBy('tanggal')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($baris as $b) {
                if ((float) $b->qty_masuk > 0) {
                    $qty = round($qty + (float) $b->qty_masuk, 4);
                    $nilai = round($nilai + (float) $b->nilai_masuk, 2);
                    $rata = $qty > 0 ? round($nilai / $qty, 4) : $rata;
                } else {
                    $keluar = round((float) $b->qty_keluar * $rata, 2);
                    $qty = round($qty - (float) $b->qty_keluar, 4);
                    $nilai = $qty <= 0 ? 0.0 : round($nilai - $keluar, 2);

                    // Nilai keluar ditulis ulang: rata-rata yang berlaku pada
                    // baris ini bisa berbeda dari saat baris itu dibuat, kalau
                    // ada mutasi sebelumnya yang dibatalkan.
                    $b->forceFill(['harga_satuan' => $rata, 'nilai_keluar' => $keluar]);
                }

                $b->forceFill([
                    'saldo_qty' => $qty,
                    'saldo_nilai' => $nilai,
                    'hpp_rata2' => $rata,
                ])->save();
            }

            $barang->forceFill([
                'stok' => $qty,
                'nilai_persediaan' => $nilai,
                'hpp_rata2' => $rata,
            ])->save();
        });
    }

    /**
     * Menyesuaikan stok ke hasil hitung fisik.
     *
     * Mengembalikan selisih nilainya: positif berarti stok fisik lebih banyak
     * daripada catatan. Pemanggilnya yang membuat jurnal selisihnya.
     */
    public function sesuaikan(Barang $barang, string|Carbon $tanggal, float $qtyFisik, ?string $keterangan = null): float
    {
        $this->pastikanBerstok($barang);

        $selisih = round($qtyFisik - (float) $barang->stok, 4);

        if (abs($selisih) < 0.00005) {
            return 0.0;
        }

        if ($selisih > 0) {
            // Barang yang lebih dinilai dengan rata-rata yang berlaku; tidak
            // ada harga perolehan baru untuk barang yang memang sudah ada.
            $nilai = round($selisih * (float) $barang->hpp_rata2, 2);
            $this->masuk($barang, $tanggal, $selisih, $nilai, 'penyesuaian', null, $keterangan);

            return $nilai;
        }

        $hasil = $this->keluar($barang, $tanggal, abs($selisih), 'penyesuaian', null, $keterangan, izinkanMinus: true);

        return -$hasil['hpp_total'];
    }

    /** Nilai seluruh persediaan pada suatu tanggal, untuk Laporan Posisi Keuangan. */
    public function nilaiPersediaan(?string $sampai = null): float
    {
        if (! $sampai) {
            return round((float) Barang::berstok()->sum('nilai_persediaan'), 2);
        }

        // Saldo pada tanggal lampau dibaca dari baris kartu stok terakhir yang
        // tidak melewati tanggal itu, per barang.
        $sub = DB::connection('tenant')->table('kartu_stok')
            ->selectRaw('barang_id, MAX(id) as id')
            ->whereDate('tanggal', '<=', $sampai)
            ->groupBy('barang_id');

        return round((float) DB::connection('tenant')->table('kartu_stok as k')
            ->joinSub($sub, 't', fn ($j) => $j->on('k.id', '=', 't.id'))
            ->sum('k.saldo_nilai'), 2);
    }

    private function pastikanBerstok(Barang $barang): void
    {
        if (! $barang->dicatatStoknya()) {
            throw new GalatPembukuan("{$barang->nama} tercatat sebagai jasa, sehingga tidak memiliki stok.");
        }
    }

    private function tanggal(string|Carbon $tanggal): string
    {
        return $tanggal instanceof Carbon ? $tanggal->toDateString() : Carbon::parse($tanggal)->toDateString();
    }
}
