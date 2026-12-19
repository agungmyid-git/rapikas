<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Barang;
use App\Models\Jurnal;
use App\Models\KartuStok;
use App\Models\Pengaturan;
use App\Models\TahunBuku;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Saldo awal: memindahkan keadaan usaha yang sudah berjalan ke dalam RapiKas.
 *
 * Hampir tidak ada UMKM yang mulai memakai sistem pembukuan pada hari pertama
 * usahanya berdiri. Yang lazim justru sebaliknya: usaha sudah jalan bertahun-
 * tahun, sudah punya stok di rak, piutang yang belum tertagih, dan utang ke
 * pemasok. Tanpa jalan memasukkan semua itu, laporan pertamanya akan salah dan
 * pemiliknya berhenti memakai sistemnya — bukan karena sistemnya rumit, tetapi
 * karena angkanya tidak cocok dengan kenyataan.
 *
 * Yang dihasilkan satu bukti jurnal berjenis "saldo_awal", bertanggal awal tahun
 * buku. Nilai persediaan tidak diketik sendiri melainkan dijumlahkan dari daftar
 * barang, supaya angka di neraca dan angka di kartu stok tidak mungkin berbeda.
 *
 * Selisih antara jumlah debit dan kredit boleh dilemparkan ke Modal Pemilik.
 * Bagi usaha perseorangan itu justru yang benar: apa pun yang tersisa sesudah
 * aset dikurangi kewajiban memang hak pemiliknya.
 */
class SaldoAwalService
{
    public function __construct(
        private JurnalService $jurnal,
        private PersediaanService $persediaan,
        private PencatatAktivitas $pencatat,
    ) {}

    /** Jurnal saldo awal yang berlaku saat ini, kalau ada. */
    public function jurnalBerlaku(): ?Jurnal
    {
        return Jurnal::where('jenis', 'saldo_awal')
            ->where('status', Jurnal::DIPOSTING)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Apakah saldo awal masih boleh dimasukkan.
     *
     * Boleh selama belum ada transaksi lain yang diposting. Sesudah pembukuan
     * berjalan, mengubah saldo awal akan menggeser seluruh angka sesudahnya —
     * termasuk harga pokok penjualan yang sudah terlanjur dilaporkan.
     */
    public function masihBolehDiisi(): bool
    {
        return ! Jurnal::where('status', Jurnal::DIPOSTING)
            ->where('jenis', '!=', 'saldo_awal')
            ->exists();
    }

    /**
     * Menyimpan saldo awal.
     *
     * @param  array<int,float>  $saldoAkun  id akun => nilai bertanda menurut saldo normalnya
     * @param  array<int,array{qty:float,nilai:float}>  $stok  id barang => kuantitas dan nilai
     */
    public function simpan(
        array $saldoAkun,
        array $stok,
        ?string $tanggal = null,
        bool $seimbangkanKeModal = true,
    ): Jurnal {
        if (! $this->masihBolehDiisi()) {
            throw new GalatPembukuan(
                'Pembukuan sudah memuat transaksi, sehingga saldo awal tidak dapat diubah lagi. '
                .'Koreksi lewat jurnal penyesuaian bila memang ada yang keliru.'
            );
        }

        $tahun = TahunBuku::aktif()
            ?? throw new GalatPembukuan('Belum ada tahun buku yang aktif.');

        $tanggal = $tanggal
            ? Carbon::parse($tanggal)->toDateString()
            : $tahun->tanggal_mulai->toDateString();

        return DB::connection('tenant')->transaction(function () use ($saldoAkun, $stok, $tanggal, $seimbangkanKeModal) {
            // Saldo awal sebelumnya dibongkar habis, bukan ditambahi. Menambahi
            // akan menggandakan angkanya setiap kali formulirnya disimpan ulang.
            $this->bongkarYangLama();

            $nilaiPersediaan = $this->masukkanStok($stok, $tanggal);
            $baris = $this->rakitBaris($saldoAkun, $nilaiPersediaan, $seimbangkanKeModal);

            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $tanggal,
                'jenis' => 'saldo_awal',
                'keterangan' => 'Saldo awal pembukuan',
            ], $baris);

            $this->pencatat->catat('dibuat', "Memasukkan saldo awal lewat jurnal {$jurnal->nomor}", $jurnal);

            return $jurnal;
        });
    }

    // ---------------------------------------------------------------- privat

    private function bongkarYangLama(): void
    {
        $lama = Jurnal::where('jenis', 'saldo_awal')->get();

        foreach ($lama as $j) {
            $j->baris()->delete();
            $j->delete();
        }

        // Kartu stok saldo awal ikut dibuang, lalu tiap barang yang terpengaruh
        // disusun ulang supaya baris sesudahnya tetap membawa saldo yang benar.
        $barangIds = KartuStok::where('jenis', 'saldo_awal')->pluck('barang_id')->unique();

        KartuStok::where('jenis', 'saldo_awal')->delete();

        foreach ($barangIds as $id) {
            if ($barang = Barang::find($id)) {
                $this->persediaan->hitungUlang($barang);
            }
        }
    }

    /** @return float jumlah nilai persediaan yang dimasukkan */
    private function masukkanStok(array $stok, string $tanggal): float
    {
        $total = 0.0;

        foreach ($stok as $barangId => $isi) {
            $qty = round((float) ($isi['qty'] ?? 0), 4);
            $nilai = round((float) ($isi['nilai'] ?? 0), 2);

            if ($qty <= 0) {
                continue;
            }

            if ($nilai <= 0) {
                throw new GalatPembukuan(
                    'Stok awal harus disertai nilai perolehannya. Tanpa itu, harga pokok penjualan '
                    .'barang tersebut akan terhitung nol dan laba yang dilaporkan menjadi terlalu besar.'
                );
            }

            $barang = Barang::findOrFail($barangId);

            $this->persediaan->masuk($barang, $tanggal, $qty, $nilai, 'saldo_awal', null, 'Saldo awal');

            $total = round($total + $nilai, 2);
        }

        return $total;
    }

    /**
     * Merakit baris jurnal dari saldo tiap akun.
     *
     * Nilai yang masuk sudah bertanda menurut saldo normal akunnya: akun kas
     * bersaldo 500.000 berarti debit 500.000; akun utang bersaldo 300.000
     * berarti kredit 300.000. Dengan begitu pemakainya cukup mengisi "berapa
     * saldonya", tanpa perlu memutuskan sisi mana.
     */
    private function rakitBaris(array $saldoAkun, float $nilaiPersediaan, bool $seimbangkanKeModal): array
    {
        $akunPersediaan = Pengaturan::akun('akun_persediaan');
        $akunModal = Pengaturan::akun('akun_modal');

        // Nilai persediaan tidak diambil dari isian: ia dijumlahkan dari daftar
        // barang, supaya neraca dan kartu stok tidak mungkin berselisih.
        $saldoAkun[$akunPersediaan->id] = $nilaiPersediaan;

        $baris = [];
        $debit = 0.0;
        $kredit = 0.0;

        foreach ($saldoAkun as $akunId => $nilai) {
            $nilai = round((float) $nilai, 2);

            if ($nilai == 0.0) {
                continue;
            }

            $akun = Akun::find($akunId);

            if (! $akun) {
                continue;
            }

            if (! $akun->masukNeraca()) {
                throw new GalatPembukuan(
                    "Akun {$akun->label()} bukan akun neraca, sehingga tidak boleh punya saldo awal. "
                    .'Pendapatan dan beban selalu mulai dari nol setiap tahun buku.'
                );
            }

            // Nilai negatif berarti saldonya berlawanan dengan saldo normal —
            // misalnya rekening bank yang sedang minus. Sah, dan dibalikkan
            // sisinya di sini.
            $sisiDebit = $akun->bersaldoDebit() ? $nilai > 0 : $nilai < 0;
            $jumlah = abs($nilai);

            $baris[] = [
                'akun_id' => $akun->id,
                'keterangan' => 'Saldo awal',
            ] + ($sisiDebit ? ['debit' => $jumlah] : ['kredit' => $jumlah]);

            $sisiDebit ? $debit = round($debit + $jumlah, 2) : $kredit = round($kredit + $jumlah, 2);
        }

        $selisih = round($debit - $kredit, 2);

        if ($selisih != 0.0) {
            if (! $seimbangkanKeModal) {
                throw new GalatPembukuan(
                    'Saldo awal belum seimbang: selisih Rp '.rupiah(abs($selisih)).'. '
                    .'Periksa kembali angkanya, atau biarkan selisihnya dibukukan sebagai Modal Pemilik.'
                );
            }

            // Aset dikurangi kewajiban adalah hak pemilik. Untuk usaha
            // perseorangan, itulah arti angka ini.
            $baris[] = [
                'akun_id' => $akunModal->id,
                'keterangan' => 'Modal pemilik pada saat saldo awal disusun',
            ] + ($selisih > 0 ? ['kredit' => abs($selisih)] : ['debit' => abs($selisih)]);
        }

        if (count($baris) < 2) {
            throw new GalatPembukuan('Saldo awal harus memuat sekurang-kurangnya dua angka.');
        }

        return $baris;
    }
}
