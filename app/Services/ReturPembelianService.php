<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\Pembelian;
use App\Models\Pengaturan;
use App\Models\ReturPembelian;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Retur pembelian: barang yang dikembalikan kepada pemasok.
 *
 * Jurnal yang dibentuk:
 *
 *     Dr  Utang Usaha / Kas          sebesar yang dikreditkan pemasok
 *     Dr  Ongkos Angkut Pembelian    bila ada ongkos yang tidak ikut kembali
 *         Cr  Persediaan             sebesar biaya perolehan barangnya
 *         Cr  PPN Masukan            bila usaha berstatus PKP
 *
 * Baris ongkos angkut itu bukan kerumitan yang dicari-cari. Saat membeli,
 * ongkos angkut dibagikan ke tiap barang sebagai bagian biaya perolehannya —
 * begitulah SAK EMKM paragraf 9.3 mengaturnya. Ketika barangnya dikembalikan,
 * pemasok mengkredit harga barangnya saja; ongkos mengangkutnya ke sini sudah
 * telanjur keluar dan tidak kembali. Selisih itu harus mendarat di suatu tempat,
 * dan tempat yang benar adalah beban — bukan disembunyikan dengan mengembalikan
 * persediaan lebih sedikit daripada yang dahulu dicatat.
 *
 * Pada pembelian tanpa ongkos angkut dan tanpa diskon, selisihnya nol dan baris
 * itu tidak muncul sama sekali.
 */
class ReturPembelianService
{
    public function __construct(
        private JurnalService $jurnal,
        private NomorService $nomor,
        private PersediaanService $persediaan,
        private PencatatAktivitas $pencatat,
    ) {}

    /**
     * @param  array<int,array{baris_id:int,qty:float}>  $baris
     */
    public function buat(Pembelian $tagihan, array $data, array $baris): ReturPembelian
    {
        if (! $tagihan->sudahDiposting()) {
            throw new GalatPembukuan(
                "Tagihan {$tagihan->nomor} belum diposting, sehingga belum ada pembelian yang bisa diretur."
            );
        }

        $siap = $this->siapkanBaris($tagihan, $baris);
        $nilai = $this->hitung($tagihan, $siap);
        $cara = $data['cara_kembali'] ?? ReturPembelian::POTONG_TAGIHAN;

        $this->pastikanCaraKembaliSah($tagihan, $cara, $nilai['total'], $data['akun_kas_id'] ?? null);
        $this->pastikanStokMencukupi($siap);

        return DB::connection('tenant')->transaction(function () use ($tagihan, $data, $siap, $nilai, $cara) {
            $tanggal = Carbon::parse($data['tanggal']);

            $retur = ReturPembelian::create([
                'nomor' => $this->nomor->berikutnya('retur_beli', $tanggal),
                'tanggal' => $tanggal->toDateString(),
                'pembelian_id' => $tagihan->id,
                'kontak_id' => $tagihan->kontak_id,
                'cara_kembali' => $cara,
                'akun_kas_id' => $cara === ReturPembelian::UANG_KEMBALI ? $data['akun_kas_id'] : null,
                'alasan' => $data['alasan'],
                'subtotal' => $nilai['dpp'],
                'ppn' => $nilai['ppn'],
                'total' => $nilai['total'],
                'total_hpp' => $nilai['persediaan'],
                'status' => ReturPembelian::DIPOSTING,
                'dibuat_oleh' => Auth::id(),
                'diposting_at' => now(),
            ]);

            $this->tulisBaris($retur, $siap);
            $this->keluarkanStok($retur, $tagihan);

            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $retur->tanggal,
                'jenis' => 'pembelian',
                'referensi' => $retur->nomor,
                'keterangan' => 'Retur pembelian '.$tagihan->nomor
                    .($tagihan->kontak ? ' kepada '.$tagihan->kontak->nama : ''),
                'sumber_jenis' => 'ReturPembelian',
                'sumber_id' => $retur->id,
            ], $this->barisJurnal($retur, $tagihan, $nilai));

            $retur->forceFill(['jurnal_id' => $jurnal->id])->save();

            $this->hitungUlangDiretur($tagihan);

            $this->pencatat->catat('dibuat', "Mencatat retur pembelian {$retur->nomor} atas {$tagihan->nomor}", $retur);

            return $retur->fresh('baris');
        });
    }

    public function batalkan(ReturPembelian $retur, string $alasan): ReturPembelian
    {
        if (! $retur->berlaku()) {
            throw new GalatPembukuan("Retur {$retur->nomor} sudah dibatalkan.");
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Pembatalan retur harus disertai alasan tertulis.');
        }

        return DB::connection('tenant')->transaction(function () use ($retur, $alasan) {
            $this->jurnal->batalkanUntukDokumen($retur->jurnal, "Pembatalan retur {$retur->nomor}: {$alasan}");
            $this->persediaan->batalkanUntuk($retur);

            $retur->forceFill([
                'status' => ReturPembelian::DIBATALKAN,
                'alasan_batal' => $alasan,
            ])->save();

            $this->hitungUlangDiretur($retur->pembelian);

            $this->pencatat->catat('dibatalkan', "Membatalkan retur {$retur->nomor}: {$alasan}", $retur);

            return $retur->fresh();
        });
    }

    /** @return array<int,float> id baris tagihan => sisa kuantitas yang masih boleh diretur */
    public function sisaDapatDiretur(Pembelian $tagihan): array
    {
        $sudah = DB::connection('tenant')->table('retur_pembelian_baris as b')
            ->join('retur_pembelian as r', 'r.id', '=', 'b.retur_pembelian_id')
            ->where('r.pembelian_id', $tagihan->id)
            ->where('r.status', ReturPembelian::DIPOSTING)
            ->groupBy('b.pembelian_baris_id')
            ->selectRaw('b.pembelian_baris_id as baris_id, SUM(b.qty) as jumlah')
            ->pluck('jumlah', 'baris_id');

        return $tagihan->baris->mapWithKeys(fn ($b) => [
            $b->id => round((float) $b->qty - (float) ($sudah[$b->id] ?? 0), 4),
        ])->all();
    }

    // ---------------------------------------------------------------- privat

    private function siapkanBaris(Pembelian $tagihan, array $baris): array
    {
        $tagihan->loadMissing('baris.barang');
        $sisa = $this->sisaDapatDiretur($tagihan);
        $siap = [];
        $urutan = 0;

        foreach ($baris as $b) {
            $qty = round((float) ($b['qty'] ?? 0), 4);

            if ($qty <= 0) {
                continue;
            }

            $asal = $tagihan->baris->firstWhere('id', (int) ($b['baris_id'] ?? 0));

            if (! $asal) {
                throw new GalatPembukuan('Ada baris retur yang tidak merujuk baris tagihan mana pun.');
            }

            if ($qty > ($sisa[$asal->id] ?? 0) + 0.00005) {
                throw new GalatPembukuan(
                    "{$asal->deskripsi} hanya bisa diretur sebanyak ".qty($sisa[$asal->id] ?? 0)
                    .' '.($asal->satuan ?: '').', sebab sisanya sudah diretur sebelumnya.'
                );
            }

            $hargaEfektif = (float) $asal->qty > 0
                ? round((float) $asal->jumlah / (float) $asal->qty, 2)
                : 0.0;

            $siap[] = [
                'pembelian_baris_id' => $asal->id,
                'barang_id' => $asal->barang_id,
                'akun_id' => $asal->akun_id,
                'deskripsi' => $asal->deskripsi,
                'qty' => $qty,
                'satuan' => $asal->satuan,
                'harga' => $hargaEfektif,
                'jumlah' => round($qty * $hargaEfektif, 2),

                // Biaya perolehan per satuan yang dahulu dicatat, sudah termasuk
                // bagian ongkos angkut dan diskonnya.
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
     * @return array{kotor:float,diskon:float,dpp:float,ppn:float,total:float,persediaan:float,selisih:float}
     */
    private function hitung(Pembelian $tagihan, array $baris): array
    {
        $kotor = round(array_sum(array_column($baris, 'jumlah')), 2);
        $subtotalTagihan = (float) $tagihan->subtotal;

        $diskon = $subtotalTagihan > 0 && (float) $tagihan->diskon > 0
            ? round((float) $tagihan->diskon * ($kotor / $subtotalTagihan), 2)
            : 0.0;

        $dpp = round($kotor - $diskon, 2);

        $ppn = (float) $tagihan->dpp > 0 && (float) $tagihan->ppn > 0
            ? round((float) $tagihan->ppn * ($dpp / (float) $tagihan->dpp), 2)
            : 0.0;

        // Nilai yang dahulu masuk ke persediaan — termasuk bagian ongkos angkut.
        $persediaan = round(array_sum(array_column($baris, 'hpp_total')), 2);

        return [
            'kotor' => $kotor,
            'diskon' => $diskon,
            'dpp' => $dpp,
            'ppn' => $ppn,
            'total' => round($dpp + $ppn, 2),
            'persediaan' => $persediaan,

            // Selisih antara biaya perolehan dan yang dikreditkan pemasok:
            // ongkos angkut yang sudah telanjur keluar dan tidak ikut kembali.
            'selisih' => round($persediaan - $dpp, 2),
        ];
    }

    private function pastikanCaraKembaliSah(Pembelian $tagihan, string $cara, float $total, ?int $akunKasId): void
    {
        if ($cara === ReturPembelian::UANG_KEMBALI) {
            if (! $akunKasId) {
                throw new GalatPembukuan('Sebutkan uangnya diterima kembali di kas atau rekening yang mana.');
            }

            return;
        }

        if ($tagihan->cara_bayar === Pembelian::TUNAI) {
            throw new GalatPembukuan(
                "Tagihan {$tagihan->nomor} adalah pembelian tunai yang sudah lunas, sehingga tidak ada utang "
                .'yang bisa dipotong. Pilihlah pengembalian uang.'
            );
        }

        if ($total > $tagihan->sisa() + 0.004) {
            throw new GalatPembukuan(
                'Nilai retur Rp '.rupiah($total).' melebihi sisa utang Rp '.rupiah($tagihan->sisa()).'. '
                .'Mintalah selisihnya dikembalikan sebagai uang, atau retur sebagian dahulu.'
            );
        }
    }

    /**
     * Barangnya harus masih ada untuk bisa dikembalikan.
     *
     * Tanpa pemeriksaan ini, stok bisa menjadi negatif — dan stok negatif
     * membuat harga pokok rata-rata kehilangan artinya.
     */
    private function pastikanStokMencukupi(array $baris): void
    {
        foreach ($baris as $b) {
            $barang = $b['barang_id'] ? Barang::find($b['barang_id']) : null;

            if (! $barang || ! $barang->dicatatStoknya()) {
                continue;
            }

            if ((float) $barang->stok < $b['qty']) {
                throw new GalatPembukuan(
                    "Stok {$barang->nama} tinggal ".qty($barang->stok).' '.$barang->satuan
                    .', tidak cukup untuk dikembalikan sebanyak '.qty($b['qty']).'. '
                    .'Barangnya mungkin sudah terlanjur terjual.'
                );
            }
        }
    }

    private function tulisBaris(ReturPembelian $retur, array $baris): void
    {
        $sekarang = now();

        $retur->baris()->insert(array_map(fn ($b) => $b + [
            'retur_pembelian_id' => $retur->id,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ], $baris));
    }

    private function keluarkanStok(ReturPembelian $retur, Pembelian $tagihan): void
    {
        foreach ($retur->baris()->with('barang')->get() as $b) {
            if (! $b->barang || ! $b->barang->dicatatStoknya()) {
                continue;
            }

            $this->persediaan->keluar(
                $b->barang,
                $retur->tanggal,
                (float) $b->qty,
                'retur_beli',
                $retur,
                "Retur {$retur->nomor} atas {$tagihan->nomor}",
            );
        }
    }

    private function barisJurnal(ReturPembelian $retur, Pembelian $tagihan, array $nilai): array
    {
        $baris = [];

        if ($retur->uangKembali()) {
            $baris[] = [
                'akun_id' => $retur->akunKas()->firstOrFail()->akun_id,
                'debit' => $nilai['total'],
                'keterangan' => 'Uang kembali dari pemasok',
            ];
        } else {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_utang')->id,
                'kontak_id' => $tagihan->kontak_id,
                'debit' => $nilai['total'],
                'keterangan' => 'Pengurang utang '.($tagihan->kontak?->nama ?? ''),
            ];
        }

        // Persediaan dikeluarkan sebesar biaya perolehan yang dahulu dicatat,
        // dikelompokkan per akun sebagaimana pembeliannya dahulu dibukukan.
        $perAkun = [];

        foreach ($retur->baris()->with('barang')->get() as $b) {
            $akunId = $b->barang && $b->barang->dicatatStoknya()
                ? $b->barang->akunPersediaan()->id
                : ($b->akun_id ?? Pengaturan::akun('akun_ongkos_angkut')->id);

            $nilaiBaris = $b->barang && $b->barang->dicatatStoknya()
                ? (float) $b->hpp_total
                : (float) $b->jumlah;

            $perAkun[$akunId] = round(($perAkun[$akunId] ?? 0) + $nilaiBaris, 2);
        }

        foreach ($perAkun as $akunId => $jumlah) {
            if ($jumlah == 0.0) {
                continue;
            }

            $baris[] = ['akun_id' => $akunId, 'kredit' => $jumlah, 'keterangan' => 'Barang dikembalikan '.$retur->nomor];
        }

        if ($nilai['ppn'] > 0) {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_ppn_masukan')->id,
                'kredit' => $nilai['ppn'],
                'keterangan' => 'PPN masukan yang ikut batal',
            ];
        }

        // Ongkos angkut yang sudah telanjur keluar dan tidak dikembalikan
        // pemasok. Nol pada pembelian yang tidak memuat ongkos angkut.
        if (abs($nilai['selisih']) >= 0.005) {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_ongkos_angkut')->id,
                'keterangan' => 'Ongkos angkut yang tidak dikembalikan pemasok',
            ] + ($nilai['selisih'] > 0
                ? ['debit' => abs($nilai['selisih'])]
                : ['kredit' => abs($nilai['selisih'])]);
        }

        return $baris;
    }

    private function hitungUlangDiretur(Pembelian $tagihan): void
    {
        $jumlah = round((float) ReturPembelian::where('pembelian_id', $tagihan->id)
            ->where('status', ReturPembelian::DIPOSTING)
            ->where('cara_kembali', ReturPembelian::POTONG_TAGIHAN)
            ->sum('total'), 2);

        $tagihan->forceFill(['diretur' => $jumlah])->save();
    }
}
