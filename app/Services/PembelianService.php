<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\Pembelian;
use App\Models\Pengaturan;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tagihan pembelian: menyimpan, memposting, dan membatalkan.
 *
 * Jurnal yang dibentuk saat posting, untuk pembelian kredit:
 *
 *     Dr  Persediaan / akun beban   sebesar nilai tiap baris
 *     Dr  PPN Masukan               bila usaha berstatus PKP
 *         Cr  Utang Usaha           sebesar total tagihan
 *
 * Diskon dari pemasok dan ongkos angkut tidak dibukukan sebagai akun tersendiri
 * melainkan dibagikan ke tiap baris menurut nilainya. SAK EMKM paragraf 9.3
 * memasukkan biaya pembelian dan biaya pengangkutan ke dalam biaya perolehan
 * persediaan, dan memisahkannya berarti harga pokok penjualan nanti dihitung
 * dari angka yang lebih rendah daripada yang sebenarnya dibayar.
 */
class PembelianService
{
    public function __construct(
        private JurnalService $jurnal,
        private NomorService $nomor,
        private PersediaanService $persediaan,
        private PencatatAktivitas $pencatat,
    ) {}

    public function buat(array $data, array $baris): Pembelian
    {
        return DB::connection('tenant')->transaction(function () use ($data, $baris) {
            $tanggal = Carbon::parse($data['tanggal']);
            $siap = $this->siapkanBaris($baris);

            $tagihan = Pembelian::create($this->pokok($data, $tanggal, $siap) + [
                'nomor' => $data['nomor'] ?? $this->nomor->berikutnya('pembelian', $tanggal),
                'status' => Pembelian::DRAF,
                'dibuat_oleh' => Auth::id(),
            ]);

            $this->tulisBaris($tagihan, $siap);
            $this->pencatat->catat('dibuat', "Membuat tagihan pembelian {$tagihan->nomor}", $tagihan);

            return $tagihan->load('baris');
        });
    }

    public function ubah(Pembelian $tagihan, array $data, array $baris): Pembelian
    {
        if (! $tagihan->draf()) {
            throw new GalatPembukuan("Tagihan {$tagihan->nomor} sudah diposting dan tidak dapat diubah. Batalkan lebih dahulu.");
        }

        return DB::connection('tenant')->transaction(function () use ($tagihan, $data, $baris) {
            $tanggal = Carbon::parse($data['tanggal']);
            $siap = $this->siapkanBaris($baris);
            $sebelum = $tagihan->only(['tanggal', 'total']);

            $tagihan->update($this->pokok($data, $tanggal, $siap));
            $tagihan->baris()->delete();
            $this->tulisBaris($tagihan, $siap);

            $this->pencatat->catat('diubah', "Mengubah tagihan {$tagihan->nomor}", $tagihan, $sebelum, $tagihan->only(['tanggal', 'total']));

            return $tagihan->fresh('baris');
        });
    }

    public function posting(Pembelian $tagihan): Pembelian
    {
        if ($tagihan->sudahDiposting()) {
            throw new GalatPembukuan("Tagihan {$tagihan->nomor} sudah diposting.");
        }

        if ($tagihan->status === Pembelian::DIBATALKAN) {
            throw new GalatPembukuan('Tagihan yang sudah dibatalkan tidak dapat diposting kembali.');
        }

        if ($tagihan->baris()->count() === 0) {
            throw new GalatPembukuan('Tagihan belum memiliki satu baris pun.');
        }

        if ($tagihan->cara_bayar === Pembelian::TUNAI && ! $tagihan->akun_kas_id) {
            throw new GalatPembukuan('Pembelian tunai harus menyebutkan uangnya dibayar dari kas atau rekening yang mana.');
        }

        if ($tagihan->cara_bayar === Pembelian::KREDIT && ! $tagihan->kontak_id) {
            throw new GalatPembukuan('Pembelian kredit harus menyebutkan pemasoknya, sebab utang harus ada yang dituju.');
        }

        return DB::connection('tenant')->transaction(function () use ($tagihan) {
            $nilai = $this->nilaiPerBaris($tagihan);

            $this->masukkanStok($tagihan, $nilai);

            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $tagihan->tanggal,
                'jenis' => 'pembelian',
                'referensi' => $tagihan->referensi ?: $tagihan->nomor,
                'keterangan' => ($tagihan->cara_bayar === Pembelian::TUNAI ? 'Pembelian tunai' : 'Pembelian kredit')
                    .' dari '.($tagihan->kontak?->nama ?? 'pemasok'),
                'sumber_jenis' => 'Pembelian',
                'sumber_id' => $tagihan->id,
            ], $this->barisJurnal($tagihan, $nilai));

            $tagihan->forceFill([
                'status' => Pembelian::DIPOSTING,
                'jurnal_id' => $jurnal->id,
                'diposting_oleh' => Auth::id(),
                'diposting_at' => now(),
                // Pembelian tunai lunas seketika; yang kredit mempertahankan
                // apa adanya. Nilai bawaan nol diambil dari sini, bukan dari
                // kolomnya, sebab model yang baru dibuat belum membaca ulang
                // nilai bawaan basis data dan masih memegang null.
                'terbayar' => $tagihan->cara_bayar === Pembelian::TUNAI
                    ? (float) $tagihan->total
                    : (float) ($tagihan->terbayar ?? 0),
            ])->save();

            $this->pencatat->catat('diposting', "Memposting tagihan {$tagihan->nomor}", $tagihan);

            return $tagihan->fresh();
        });
    }

    /**
     * Membatalkan tagihan yang sudah diposting.
     *
     * Selain memeriksa pembayaran, pembatalan juga ditolak bila barangnya sudah
     * terjual. Mengembalikan stok yang sudah keluar akan membuat kartu stok
     * bersaldo negatif pada tanggal-tanggal di antaranya, dan harga pokok
     * penjualan yang terlanjur dibukukan berasal dari pembelian yang kini
     * dinyatakan tidak pernah terjadi.
     */
    public function batalkan(Pembelian $tagihan, string $alasan): Pembelian
    {
        if ($tagihan->status === Pembelian::DIBATALKAN) {
            throw new GalatPembukuan("Tagihan {$tagihan->nomor} sudah dibatalkan.");
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Pembatalan tagihan harus disertai alasan tertulis.');
        }

        if ($tagihan->cara_bayar === Pembelian::KREDIT && (float) $tagihan->terbayar > 0) {
            throw new GalatPembukuan(
                "Tagihan {$tagihan->nomor} sudah dibayar sebesar Rp ".rupiah($tagihan->terbayar).'. '
                .'Batalkan pembayarannya terlebih dahulu.'
            );
        }

        $this->pastikanStokMasihAda($tagihan);

        return DB::connection('tenant')->transaction(function () use ($tagihan, $alasan) {
            $this->jurnal->batalkanUntukDokumen($tagihan->jurnal, "Pembatalan tagihan {$tagihan->nomor}: {$alasan}");
            $this->persediaan->batalkanUntuk($tagihan);

            $tagihan->forceFill([
                'status' => Pembelian::DIBATALKAN,
                'alasan_batal' => $alasan,
                'terbayar' => 0,
            ])->save();

            $this->pencatat->catat('dibatalkan', "Membatalkan tagihan {$tagihan->nomor}: {$alasan}", $tagihan);

            return $tagihan->fresh();
        });
    }

    public function hapus(Pembelian $tagihan): void
    {
        if (! $tagihan->draf()) {
            throw new GalatPembukuan('Hanya tagihan berstatus draf yang dapat dihapus.');
        }

        $nomor = $tagihan->nomor;
        $tagihan->delete();

        $this->pencatat->catat('dihapus', "Menghapus tagihan draf {$nomor}");
    }

    // ---------------------------------------------------------------- privat

    private function pokok(array $data, Carbon $tanggal, array $baris): array
    {
        $usaha = usaha_aktif();

        $subtotal = round(array_sum(array_column($baris, 'jumlah')), 2);
        $diskon = round((float) ($data['diskon'] ?? 0), 2);
        $kirim = round((float) ($data['biaya_kirim'] ?? 0), 2);

        if ($diskon > $subtotal) {
            throw new GalatPembukuan('Diskon tidak boleh melebihi jumlah barangnya.');
        }

        $dpp = round($subtotal - $diskon, 2);

        // PPN Masukan hanya dapat dikreditkan oleh Pengusaha Kena Pajak. Bagi
        // usaha yang belum PKP, PPN yang dibayar ke pemasok adalah bagian dari
        // harga perolehan barang, bukan aset tersendiri — karena itu ia tidak
        // dipisahkan di sini melainkan sudah termasuk dalam harga barisnya.
        $ppn = $usaha?->memungutPpn()
            ? round($dpp * (float) $usaha->tarif_ppn / 100, 2)
            : 0.0;

        $caraBayar = $data['cara_bayar'] ?? Pembelian::TUNAI;

        return [
            'tanggal' => $tanggal->toDateString(),
            'jatuh_tempo' => $caraBayar === Pembelian::KREDIT
                ? ($data['jatuh_tempo'] ?? $tanggal->copy()->addDays((int) ($data['tempo_hari'] ?? 0))->toDateString())
                : null,
            'kontak_id' => $data['kontak_id'] ?? null,
            'cara_bayar' => $caraBayar,
            'akun_kas_id' => $caraBayar === Pembelian::TUNAI ? ($data['akun_kas_id'] ?? null) : null,
            'referensi' => $data['referensi'] ?? null,
            'keterangan' => $data['keterangan'] ?? null,
            'subtotal' => $subtotal,
            'diskon' => $diskon,
            'biaya_kirim' => $kirim,
            'dpp' => $dpp,
            'ppn' => $ppn,
            'total' => round($dpp + $ppn + $kirim, 2),
        ];
    }

    private function siapkanBaris(array $baris): array
    {
        $siap = [];
        $urutan = 0;

        foreach ($baris as $b) {
            $qty = round((float) ($b['qty'] ?? 0), 4);
            $harga = round((float) ($b['harga'] ?? 0), 2);

            if ($qty == 0.0) {
                continue;
            }

            if ($qty < 0) {
                throw new GalatPembukuan('Kuantitas tidak boleh negatif. Untuk pengembalian barang, buatlah retur pembelian.');
            }

            $barang = isset($b['barang_id']) && $b['barang_id'] ? Barang::find($b['barang_id']) : null;

            if (! $barang && empty($b['akun_id'])) {
                throw new GalatPembukuan('Setiap baris tagihan harus menyebutkan barang, atau akun beban bila bukan barang.');
            }

            $kotor = round($qty * $harga, 2);
            $diskonPersen = round((float) ($b['diskon_persen'] ?? 0), 2);
            $diskonNilai = $diskonPersen > 0
                ? round($kotor * $diskonPersen / 100, 2)
                : round((float) ($b['diskon_nilai'] ?? 0), 2);

            $siap[] = [
                'barang_id' => $barang?->id,
                'akun_id' => $b['akun_id'] ?? null,
                'deskripsi' => $b['deskripsi'] ?? $barang?->nama ?? '-',
                'qty' => $qty,
                'satuan' => $b['satuan'] ?? $barang?->satuan,
                'harga' => $harga,
                'diskon_persen' => $diskonPersen,
                'diskon_nilai' => $diskonNilai,
                'jumlah' => round($kotor - $diskonNilai, 2),
                'hpp_satuan' => 0,
                'hpp_total' => 0,
                'urutan' => $urutan++,
            ];
        }

        if ($siap === []) {
            throw new GalatPembukuan('Tagihan harus memuat sekurang-kurangnya satu baris berisi.');
        }

        return $siap;
    }

    private function tulisBaris(Pembelian $tagihan, array $baris): void
    {
        $sekarang = now();

        $tagihan->baris()->insert(array_map(fn ($b) => $b + [
            'pembelian_id' => $tagihan->id,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ], $baris));
    }

    /**
     * Nilai perolehan tiap baris setelah diskon dan ongkos angkut dibagikan.
     *
     * Pembagiannya menurut nilai baris. Sisa pembulatan dibebankan ke baris
     * terakhir, supaya jumlah seluruh baris tetap persis sama dengan dasar
     * pengenaan pajak ditambah ongkos angkut — kalau tidak, jurnalnya meleset
     * satu atau dua rupiah dan penolakan "belum seimbang" akan muncul tanpa
     * sebab yang bisa dijelaskan kepada pemakainya.
     *
     * @return array<int,float> nilai per id baris
     */
    private function nilaiPerBaris(Pembelian $tagihan): array
    {
        $baris = $tagihan->baris()->get();
        $subtotal = (float) $tagihan->subtotal;
        $sasaran = round((float) $tagihan->dpp + (float) $tagihan->biaya_kirim, 2);

        if ($subtotal <= 0) {
            return $baris->mapWithKeys(fn ($b) => [$b->id => 0.0])->all();
        }

        $nilai = [];
        $terpakai = 0.0;
        $terakhir = $baris->last();

        foreach ($baris as $b) {
            if ($b->id === $terakhir->id) {
                $nilai[$b->id] = round($sasaran - $terpakai, 2);

                break;
            }

            $bagian = round($sasaran * ((float) $b->jumlah / $subtotal), 2);
            $nilai[$b->id] = $bagian;
            $terpakai = round($terpakai + $bagian, 2);
        }

        return $nilai;
    }

    private function masukkanStok(Pembelian $tagihan, array $nilai): void
    {
        foreach ($tagihan->baris()->with('barang')->get() as $b) {
            if (! $b->barang || ! $b->barang->dicatatStoknya()) {
                continue;
            }

            $nilaiBaris = $nilai[$b->id] ?? (float) $b->jumlah;

            $this->persediaan->masuk(
                $b->barang,
                $tagihan->tanggal,
                (float) $b->qty,
                $nilaiBaris,
                'pembelian',
                $tagihan,
                "Tagihan {$tagihan->nomor}",
            );

            $b->forceFill([
                'hpp_satuan' => (float) $b->qty > 0 ? round($nilaiBaris / (float) $b->qty, 4) : 0,
                'hpp_total' => $nilaiBaris,
            ])->save();
        }
    }

    private function barisJurnal(Pembelian $tagihan, array $nilai): array
    {
        $perAkun = [];

        foreach ($tagihan->baris()->with('barang')->get() as $b) {
            $akunId = $b->barang && $b->barang->dicatatStoknya()
                ? $b->barang->akunPersediaan()->id
                : ($b->akun_id ?? Pengaturan::akun('akun_ongkos_angkut')->id);

            $perAkun[$akunId] = round(($perAkun[$akunId] ?? 0) + ($nilai[$b->id] ?? (float) $b->jumlah), 2);
        }

        $baris = [];

        foreach ($perAkun as $akunId => $jumlah) {
            if ($jumlah == 0.0) {
                continue;
            }

            $baris[] = ['akun_id' => $akunId, 'debit' => $jumlah, 'keterangan' => 'Pembelian '.$tagihan->nomor];
        }

        if ((float) $tagihan->ppn > 0) {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_ppn_masukan')->id,
                'debit' => (float) $tagihan->ppn,
                'keterangan' => 'PPN masukan '.$tagihan->nomor,
            ];
        }

        if ($tagihan->cara_bayar === Pembelian::TUNAI) {
            $baris[] = [
                'akun_id' => $tagihan->akunKas()->firstOrFail()->akun_id,
                'kredit' => (float) $tagihan->total,
                'keterangan' => 'Pembayaran tunai '.$tagihan->nomor,
            ];
        } else {
            $baris[] = [
                'akun_id' => Pengaturan::akun('akun_utang')->id,
                'kontak_id' => $tagihan->kontak_id,
                'kredit' => (float) $tagihan->total,
                'keterangan' => 'Utang kepada '.($tagihan->kontak?->nama ?? ''),
            ];
        }

        return $baris;
    }

    /** Menolak pembatalan bila barang yang dibeli sudah keluar lagi. */
    private function pastikanStokMasihAda(Pembelian $tagihan): void
    {
        foreach ($tagihan->baris()->with('barang')->get() as $b) {
            if (! $b->barang || ! $b->barang->dicatatStoknya()) {
                continue;
            }

            if ((float) $b->barang->stok < (float) $b->qty) {
                throw new GalatPembukuan(
                    "Sebagian {$b->barang->nama} dari tagihan ini sudah terjual atau terpakai, "
                    .'sehingga pembeliannya tidak dapat dibatalkan. Buatlah retur pembelian bila barangnya dikembalikan ke pemasok.'
                );
            }
        }
    }
}
