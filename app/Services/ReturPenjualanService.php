<?php

namespace App\Services;

use App\Models\Pengaturan;
use App\Models\Penjualan;
use App\Models\ReturPenjualan;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Retur penjualan: barang yang dikembalikan pelanggan.
 *
 * Jurnal yang dibentuk:
 *
 *     Dr  Retur Penjualan          sebesar harga jual barang yang kembali
 *     Dr  PPN Keluaran             bila usaha berstatus PKP
 *         Cr  Potongan Penjualan   bagian diskon faktur yang ikut batal
 *         Cr  Piutang Usaha / Kas  sebesar yang dikembalikan kepada pelanggan
 *
 *     Dr  Persediaan               sebesar harga pokok barang yang kembali
 *         Cr  Harga Pokok Penjualan
 *
 * Retur dicatat ke akun Retur Penjualan, bukan dengan mengurangi akun
 * Penjualan. Peredaran bruto dan retur perlu terlihat terpisah: yang pertama
 * adalah dasar PPh Final, dan yang kedua adalah ukuran seberapa sering barang
 * dikembalikan — dua hal yang sama-sama ingin diketahui dan hilang kalau
 * keduanya disaling-hapuskan.
 *
 * Harga pokoknya diambil dari baris faktur asalnya, bukan dari rata-rata yang
 * berlaku sekarang. Rata-rata sudah bergeser oleh pembelian sesudahnya, dan
 * memakai angka baru membuat laba penjualan yang sudah dilaporkan ikut berubah.
 */
class ReturPenjualanService
{
    public function __construct(
        private JurnalService $jurnal,
        private NomorService $nomor,
        private PersediaanService $persediaan,
        private PencatatAktivitas $pencatat,
    ) {}

    /**
     * Mencatat retur sekaligus mempostingnya.
     *
     * Tidak ada tahap draf: pengembalian barang adalah peristiwa yang sudah
     * terjadi di depan meja, bukan rencana yang perlu ditinjau dahulu. Kalau
     * ternyata keliru, returnya dibatalkan.
     *
     * @param  array<int,array{baris_id:int,qty:float}>  $baris
     */
    public function buat(Penjualan $faktur, array $data, array $baris): ReturPenjualan
    {
        if (! $faktur->sudahDiposting()) {
            throw new GalatPembukuan(
                "Faktur {$faktur->nomor} belum diposting, sehingga belum ada penjualan yang bisa diretur."
            );
        }

        $siap = $this->siapkanBaris($faktur, $baris);
        $nilai = $this->hitung($faktur, $siap);
        $cara = $data['cara_kembali'] ?? ReturPenjualan::POTONG_TAGIHAN;

        $this->pastikanCaraKembaliSah($faktur, $cara, $nilai['total'], $data['akun_kas_id'] ?? null);

        return DB::connection('tenant')->transaction(function () use ($faktur, $data, $siap, $nilai, $cara) {
            $tanggal = Carbon::parse($data['tanggal']);

            $retur = ReturPenjualan::create([
                'nomor' => $this->nomor->berikutnya('retur_jual', $tanggal),
                'tanggal' => $tanggal->toDateString(),
                'penjualan_id' => $faktur->id,
                'kontak_id' => $faktur->kontak_id,
                'cara_kembali' => $cara,
                'akun_kas_id' => $cara === ReturPenjualan::UANG_KEMBALI ? $data['akun_kas_id'] : null,
                'alasan' => $data['alasan'],
                'subtotal' => $nilai['dpp'],
                'ppn' => $nilai['ppn'],
                'total' => $nilai['total'],
                'status' => ReturPenjualan::DIPOSTING,
                'dibuat_oleh' => Auth::id(),
                'diposting_at' => now(),
            ]);

            $this->tulisBaris($retur, $siap);

            $totalHpp = $this->masukkanStok($retur, $faktur);
            $retur->forceFill(['total_hpp' => $totalHpp])->save();

            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $retur->tanggal,
                'jenis' => 'penjualan',
                'referensi' => $retur->nomor,
                'keterangan' => 'Retur penjualan '.$faktur->nomor
                    .($faktur->kontak ? ' dari '.$faktur->kontak->nama : ''),
                'sumber_jenis' => 'ReturPenjualan',
                'sumber_id' => $retur->id,
            ], $this->barisJurnal($retur, $faktur, $nilai, $totalHpp));

            $retur->forceFill(['jurnal_id' => $jurnal->id])->save();

            $this->hitungUlangDiretur($faktur);

            $this->pencatat->catat('dibuat', "Mencatat retur penjualan {$retur->nomor} atas {$faktur->nomor}", $retur);

            return $retur->fresh('baris');
        });
    }

    /**
     * Membatalkan retur.
     *
     * Stok yang tadi masuk kembali dikeluarkan lagi, jurnalnya dibatalkan, dan
     * sisa tagihan fakturnya dipulihkan seperti sebelum retur dicatat.
     */
    public function batalkan(ReturPenjualan $retur, string $alasan): ReturPenjualan
    {
        if (! $retur->berlaku()) {
            throw new GalatPembukuan("Retur {$retur->nomor} sudah dibatalkan.");
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Pembatalan retur harus disertai alasan tertulis.');
        }

        $this->pastikanBarangMasihAda($retur);

        return DB::connection('tenant')->transaction(function () use ($retur, $alasan) {
            $this->jurnal->batalkanUntukDokumen($retur->jurnal, "Pembatalan retur {$retur->nomor}: {$alasan}");
            $this->persediaan->batalkanUntuk($retur);

            $retur->forceFill([
                'status' => ReturPenjualan::DIBATALKAN,
                'alasan_batal' => $alasan,
                'total_hpp' => 0,
            ])->save();

            $this->hitungUlangDiretur($retur->penjualan);

            $this->pencatat->catat('dibatalkan', "Membatalkan retur {$retur->nomor}: {$alasan}", $retur);

            return $retur->fresh();
        });
    }

    /**
     * Sisa kuantitas tiap baris faktur yang masih boleh diretur.
     *
     * @return array<int,float> id baris faktur => sisa kuantitas
     */
    public function sisaDapatDiretur(Penjualan $faktur): array
    {
        $sudah = DB::connection('tenant')->table('retur_penjualan_baris as b')
            ->join('retur_penjualan as r', 'r.id', '=', 'b.retur_penjualan_id')
            ->where('r.penjualan_id', $faktur->id)
            ->where('r.status', ReturPenjualan::DIPOSTING)
            ->groupBy('b.penjualan_baris_id')
            ->selectRaw('b.penjualan_baris_id as baris_id, SUM(b.qty) as jumlah')
            ->pluck('jumlah', 'baris_id');

        return $faktur->baris->mapWithKeys(fn ($b) => [
            $b->id => round((float) $b->qty - (float) ($sudah[$b->id] ?? 0), 4),
        ])->all();
    }

    // ---------------------------------------------------------------- privat

    private function siapkanBaris(Penjualan $faktur, array $baris): array
    {
        $faktur->loadMissing('baris.barang');
        $sisa = $this->sisaDapatDiretur($faktur);
        $siap = [];
        $urutan = 0;

        foreach ($baris as $b) {
            $qty = round((float) ($b['qty'] ?? 0), 4);

            if ($qty <= 0) {
                continue;
            }

            $asal = $faktur->baris->firstWhere('id', (int) ($b['baris_id'] ?? 0));

            if (! $asal) {
                throw new GalatPembukuan('Ada baris retur yang tidak merujuk baris faktur mana pun.');
            }

            if ($qty > ($sisa[$asal->id] ?? 0) + 0.00005) {
                throw new GalatPembukuan(
                    "{$asal->deskripsi} hanya bisa diretur sebanyak ".qty($sisa[$asal->id] ?? 0)
                    .' '.($asal->satuan ?: '').', sebab sisanya sudah diretur sebelumnya atau memang tidak sebanyak itu terjual.'
                );
            }

            // Harga yang dipakai adalah harga bersih baris itu — sesudah diskon
            // per baris. Memakai harga daftar akan mengembalikan lebih banyak
            // daripada yang pernah ditagihkan.
            $hargaEfektif = (float) $asal->qty > 0
                ? round((float) $asal->jumlah / (float) $asal->qty, 2)
                : 0.0;

            $siap[] = [
                'penjualan_baris_id' => $asal->id,
                'barang_id' => $asal->barang_id,
                'akun_id' => $asal->akun_id,
                'deskripsi' => $asal->deskripsi,
                'qty' => $qty,
                'satuan' => $asal->satuan,
                'harga' => $hargaEfektif,
                'jumlah' => round($qty * $hargaEfektif, 2),
                'hpp_satuan' => (float) $asal->hpp_satuan,
                'hpp_total' => round($qty * (float) $asal->hpp_satuan, 2),
                'urutan' => $urutan++,
            ];
        }

        if ($siap === []) {
            throw new GalatPembukuan('Retur harus memuat sekurang-kurangnya satu barang.');
        }

        return $siap;
    }

    /**
     * Nilai retur, berikut bagian diskon faktur yang ikut batal.
     *
     * Diskon faktur diberikan atas seluruh belanjaan. Kalau separuh barangnya
     * dikembalikan, separuh diskonnya pun ikut batal — kalau tidak, pelanggan
     * menerima kembali lebih banyak daripada yang dahulu ia bayarkan.
     *
     * @return array{kotor:float,diskon:float,dpp:float,ppn:float,total:float}
     */
    private function hitung(Penjualan $faktur, array $baris): array
    {
        $kotor = round(array_sum(array_column($baris, 'jumlah')), 2);
        $subtotalFaktur = (float) $faktur->subtotal;

        $diskon = $subtotalFaktur > 0 && (float) $faktur->diskon > 0
            ? round((float) $faktur->diskon * ($kotor / $subtotalFaktur), 2)
            : 0.0;

        $dpp = round($kotor - $diskon, 2);

        // Tarif PPN diambil dari fakturnya, bukan dari pengaturan sekarang:
        // status PKP bisa berubah, dan yang dikembalikan adalah pajak yang
        // dahulu benar-benar dipungut.
        $ppn = (float) $faktur->dpp > 0 && (float) $faktur->ppn > 0
            ? round((float) $faktur->ppn * ($dpp / (float) $faktur->dpp), 2)
            : 0.0;

        return [
            'kotor' => $kotor,
            'diskon' => $diskon,
            'dpp' => $dpp,
            'ppn' => $ppn,
            'total' => round($dpp + $ppn, 2),
        ];
    }

    private function pastikanCaraKembaliSah(Penjualan $faktur, string $cara, float $total, ?int $akunKasId): void
    {
        if ($cara === ReturPenjualan::UANG_KEMBALI) {
            if (! $akunKasId) {
                throw new GalatPembukuan('Sebutkan uangnya dikembalikan dari kas atau rekening yang mana.');
            }

            return;
        }

        if ($faktur->cara_bayar === Penjualan::TUNAI) {
            throw new GalatPembukuan(
                "Faktur {$faktur->nomor} adalah penjualan tunai yang sudah lunas, sehingga tidak ada tagihan "
                .'yang bisa dipotong. Pilihlah pengembalian uang.'
            );
        }

        if ($total > $faktur->sisa() + 0.004) {
            throw new GalatPembukuan(
                'Nilai retur Rp '.rupiah($total).' melebihi sisa tagihan Rp '.rupiah($faktur->sisa()).'. '
                .'Kembalikan selisihnya sebagai uang, atau retur sebagian dahulu.'
            );
        }
    }

    private function tulisBaris(ReturPenjualan $retur, array $baris): void
    {
        $sekarang = now();

        $retur->baris()->insert(array_map(fn ($b) => $b + [
            'retur_penjualan_id' => $retur->id,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ], $baris));
    }

    /** Memasukkan barang kembali ke gudang pada harga pokok saat ia dijual. */
    private function masukkanStok(ReturPenjualan $retur, Penjualan $faktur): float
    {
        $total = 0.0;

        foreach ($retur->baris()->with('barang')->get() as $b) {
            if (! $b->barang || ! $b->barang->dicatatStoknya() || (float) $b->hpp_total <= 0) {
                continue;
            }

            $this->persediaan->masuk(
                $b->barang,
                $retur->tanggal,
                (float) $b->qty,
                (float) $b->hpp_total,
                'retur_jual',
                $retur,
                "Retur {$retur->nomor} atas {$faktur->nomor}",
            );

            $total = round($total + (float) $b->hpp_total, 2);
        }

        return $total;
    }

    private function barisJurnal(ReturPenjualan $retur, Penjualan $faktur, array $nilai, float $totalHpp): array
    {
        $baris = [];

        $baris[] = [
            'akun_id' => Pengaturan::akun('akun_retur_penjualan')->id,
            'debit' => $nilai['kotor'],
            'keterangan' => 'Retur atas '.$faktur->nomor,
        ];

        if ($nilai['ppn'] > 0) {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_ppn_keluaran')->id,
                'debit' => $nilai['ppn'],
                'keterangan' => 'PPN keluaran yang dikembalikan',
            ];
        }

        if ($nilai['diskon'] > 0) {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_diskon_penjualan')->id,
                'kredit' => $nilai['diskon'],
                'keterangan' => 'Bagian potongan penjualan yang ikut batal',
            ];
        }

        if ($retur->uangKembali()) {
            $baris[] = [
                'akun_id' => $retur->akunKas()->firstOrFail()->akun_id,
                'kredit' => $nilai['total'],
                'keterangan' => 'Pengembalian uang kepada pelanggan',
            ];
        } else {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_piutang')->id,
                'kontak_id' => $faktur->kontak_id,
                'kredit' => $nilai['total'],
                'keterangan' => 'Pengurang piutang '.($faktur->kontak?->nama ?? ''),
            ];
        }

        // Harga pokok dikembalikan ke persediaan, dikelompokkan per akun
        // sebagaimana saat penjualannya dahulu dibukukan.
        if ($totalHpp > 0) {
            $persediaan = [];
            $hpp = [];

            foreach ($retur->baris()->with('barang')->get() as $b) {
                if (! $b->barang || ! $b->barang->dicatatStoknya() || (float) $b->hpp_total <= 0) {
                    continue;
                }

                $akunPersediaan = $b->barang->akunPersediaan()->id;
                $akunHpp = $b->barang->akunHpp()->id;

                $persediaan[$akunPersediaan] = round(($persediaan[$akunPersediaan] ?? 0) + (float) $b->hpp_total, 2);
                $hpp[$akunHpp] = round(($hpp[$akunHpp] ?? 0) + (float) $b->hpp_total, 2);
            }

            foreach ($persediaan as $akunId => $jumlah) {
                $baris[] = ['akun_id' => $akunId, 'debit' => $jumlah, 'keterangan' => 'Barang kembali ke gudang'];
            }

            foreach ($hpp as $akunId => $jumlah) {
                $baris[] = ['akun_id' => $akunId, 'kredit' => $jumlah, 'keterangan' => 'Pembalik harga pokok'];
            }
        }

        return $baris;
    }

    /** Menolak pembatalan bila barang yang tadi kembali sudah terjual lagi. */
    private function pastikanBarangMasihAda(ReturPenjualan $retur): void
    {
        foreach ($retur->baris()->with('barang')->get() as $b) {
            if (! $b->barang || ! $b->barang->dicatatStoknya()) {
                continue;
            }

            if ((float) $b->barang->stok < (float) $b->qty) {
                throw new GalatPembukuan(
                    "Sebagian {$b->barang->nama} yang tadi kembali sudah terjual lagi, sehingga retur ini "
                    .'tidak dapat dibatalkan.'
                );
            }
        }
    }

    /**
     * Menghitung ulang nilai retur yang memotong tagihan.
     *
     * Dihitung ulang dari seluruh retur yang masih berlaku, bukan ditambah atau
     * dikurangi bertahap: satu pembatalan yang meleset akan menyisakan angka
     * yang tidak bisa ditelusuri lagi.
     */
    private function hitungUlangDiretur(Penjualan $faktur): void
    {
        $jumlah = round((float) ReturPenjualan::where('penjualan_id', $faktur->id)
            ->where('status', ReturPenjualan::DIPOSTING)
            ->where('cara_kembali', ReturPenjualan::POTONG_TAGIHAN)
            ->sum('total'), 2);

        $faktur->forceFill(['diretur' => $jumlah])->save();
    }
}
