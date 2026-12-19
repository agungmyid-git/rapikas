<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Pembayaran;
use App\Models\PembayaranAlokasi;
use App\Models\Pembelian;
use App\Models\Pengaturan;
use App\Models\Penjualan;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Pelunasan faktur penjualan dan tagihan pembelian.
 *
 * Jurnalnya sederhana dan justru karena itu perlu dijaga:
 *
 *     Penerimaan   Dr  Kas/Bank        Cr  Piutang Usaha
 *     Pengeluaran  Dr  Utang Usaha     Cr  Kas/Bank
 *
 * Tidak ada akun pendapatan atau beban yang tersentuh. Kesalahan yang paling
 * sering merusak laporan laba rugi UMKM adalah mencatat penerimaan piutang
 * sebagai pendapatan baru — satu penjualan lalu terhitung dua kali, dan pajak
 * yang terutang ikut menggelembung.
 *
 * Kolom terbayar pada faktur diperbarui hanya dari sini, dan selalu dihitung
 * ulang dari jumlah alokasinya, bukan ditambah-kurangi. Menambah-kurangi akan
 * meleset begitu ada satu alokasi yang gagal tersimpan.
 */
class PembayaranService
{
    public function __construct(
        private JurnalService $jurnal,
        private NomorService $nomor,
        private PencatatAktivitas $pencatat,
    ) {}

    /**
     * @param  array<int,array{penjualan_id?:int,pembelian_id?:int,jumlah:float}>  $alokasi
     */
    public function buat(array $data, array $alokasi): Pembayaran
    {
        $arah = $data['arah'] ?? Pembayaran::MASUK;
        $jumlah = round((float) ($data['jumlah'] ?? 0), 2);

        if ($jumlah <= 0) {
            throw new GalatPembukuan('Jumlah pembayaran harus lebih besar dari nol.');
        }

        return DB::connection('tenant')->transaction(function () use ($data, $alokasi, $arah, $jumlah) {
            $tanggal = Carbon::parse($data['tanggal']);

            $bayar = Pembayaran::create([
                'nomor' => $data['nomor'] ?? $this->nomor->berikutnya($arah === Pembayaran::MASUK ? 'terima' : 'bayar', $tanggal),
                'tanggal' => $tanggal->toDateString(),
                'arah' => $arah,
                'kontak_id' => $data['kontak_id'] ?? null,
                'akun_kas_id' => $data['akun_kas_id'],
                'jumlah' => $jumlah,
                'metode' => $data['metode'] ?? 'tunai',
                'referensi' => $data['referensi'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
                'status' => Pembayaran::DRAF,
                'dibuat_oleh' => Auth::id(),
            ]);

            $this->tulisAlokasi($bayar, $alokasi);
            $this->pencatat->catat('dibuat', "Membuat pembayaran {$bayar->nomor}", $bayar);

            return $bayar->load('alokasi');
        });
    }

    public function ubah(Pembayaran $bayar, array $data, array $alokasi): Pembayaran
    {
        if ($bayar->sudahDiposting()) {
            throw new GalatPembukuan("Pembayaran {$bayar->nomor} sudah diposting dan tidak dapat diubah. Batalkan lebih dahulu.");
        }

        return DB::connection('tenant')->transaction(function () use ($bayar, $data, $alokasi) {
            $bayar->update([
                'tanggal' => Carbon::parse($data['tanggal'])->toDateString(),
                'kontak_id' => $data['kontak_id'] ?? null,
                'akun_kas_id' => $data['akun_kas_id'],
                'jumlah' => round((float) $data['jumlah'], 2),
                'metode' => $data['metode'] ?? 'tunai',
                'referensi' => $data['referensi'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
            ]);

            $bayar->alokasi()->delete();
            $this->tulisAlokasi($bayar, $alokasi);

            return $bayar->fresh('alokasi');
        });
    }

    public function posting(Pembayaran $bayar): Pembayaran
    {
        if ($bayar->sudahDiposting()) {
            throw new GalatPembukuan("Pembayaran {$bayar->nomor} sudah diposting.");
        }

        if ($bayar->status === Pembayaran::DIBATALKAN) {
            throw new GalatPembukuan('Pembayaran yang sudah dibatalkan tidak dapat diposting kembali.');
        }

        return DB::connection('tenant')->transaction(function () use ($bayar) {
            $jurnal = $this->jurnal->buatDanPosting([
                'tanggal' => $bayar->tanggal,
                'jenis' => 'pembayaran',
                'referensi' => $bayar->referensi ?: $bayar->nomor,
                'keterangan' => ($bayar->arah === Pembayaran::MASUK ? 'Penerimaan dari ' : 'Pembayaran kepada ')
                    .($bayar->kontak?->nama ?? '-'),
                'sumber_jenis' => 'Pembayaran',
                'sumber_id' => $bayar->id,
            ], $this->barisJurnal($bayar));

            $bayar->forceFill([
                'status' => Pembayaran::DIPOSTING,
                'jurnal_id' => $jurnal->id,
                'diposting_at' => now(),
            ])->save();

            $this->segarkanFaktur($bayar);
            $this->pencatat->catat('diposting', "Memposting pembayaran {$bayar->nomor}", $bayar);

            return $bayar->fresh();
        });
    }

    public function batalkan(Pembayaran $bayar, string $alasan): Pembayaran
    {
        if ($bayar->status === Pembayaran::DIBATALKAN) {
            throw new GalatPembukuan("Pembayaran {$bayar->nomor} sudah dibatalkan.");
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Pembatalan pembayaran harus disertai alasan tertulis.');
        }

        return DB::connection('tenant')->transaction(function () use ($bayar, $alasan) {
            $this->jurnal->batalkanUntukDokumen($bayar->jurnal, "Pembatalan pembayaran {$bayar->nomor}: {$alasan}");

            // Faktur yang tadinya dilunasi pembayaran ini dicatat lebih dahulu,
            // sebab sesudah alokasinya dihapus tidak ada lagi yang menunjuk ke
            // faktur mana kolom terbayar-nya perlu dihitung ulang.
            $terkena = $bayar->alokasi()->get();

            $bayar->alokasi()->delete();

            $bayar->forceFill([
                'status' => Pembayaran::DIBATALKAN,
                'alasan_batal' => $alasan,
            ])->save();

            foreach ($terkena as $a) {
                if ($a->penjualan_id) {
                    $this->hitungUlangTerbayar(Penjualan::find($a->penjualan_id));
                }
                if ($a->pembelian_id) {
                    $this->hitungUlangTerbayar(Pembelian::find($a->pembelian_id));
                }
            }

            $this->pencatat->catat('dibatalkan', "Membatalkan pembayaran {$bayar->nomor}: {$alasan}", $bayar);

            return $bayar->fresh();
        });
    }

    /**
     * Melunasi satu faktur sekaligus — jalan pintas untuk keadaan yang paling
     * lazim: pelanggan datang membayar satu nota, penuh, hari ini.
     */
    public function lunasiSatu(Penjualan|Pembelian $faktur, array $data): Pembayaran
    {
        $sisa = $faktur->sisa();

        if ($sisa <= 0) {
            throw new GalatPembukuan("Dokumen {$faktur->nomor} sudah lunas.");
        }

        $jumlah = round((float) ($data['jumlah'] ?? $sisa), 2);
        $masuk = $faktur instanceof Penjualan;

        $bayar = $this->buat([
            'tanggal' => $data['tanggal'] ?? now()->toDateString(),
            'arah' => $masuk ? Pembayaran::MASUK : Pembayaran::KELUAR,
            'kontak_id' => $faktur->kontak_id,
            'akun_kas_id' => $data['akun_kas_id'],
            'jumlah' => $jumlah,
            'metode' => $data['metode'] ?? 'tunai',
            'referensi' => $data['referensi'] ?? null,
            'keterangan' => $data['keterangan'] ?? "Pelunasan {$faktur->nomor}",
        ], [[
            $masuk ? 'penjualan_id' : 'pembelian_id' => $faktur->id,
            'jumlah' => $jumlah,
        ]]);

        return $this->posting($bayar);
    }

    // ---------------------------------------------------------------- privat

    private function tulisAlokasi(Pembayaran $bayar, array $alokasi): void
    {
        $total = 0.0;

        foreach ($alokasi as $a) {
            $jumlah = round((float) ($a['jumlah'] ?? 0), 2);

            if ($jumlah <= 0) {
                continue;
            }

            $faktur = isset($a['penjualan_id']) && $a['penjualan_id']
                ? Penjualan::find($a['penjualan_id'])
                : (isset($a['pembelian_id']) && $a['pembelian_id'] ? Pembelian::find($a['pembelian_id']) : null);

            if (! $faktur) {
                throw new GalatPembukuan('Ada alokasi pembayaran yang tidak menunjuk faktur mana pun.');
            }

            if (! $faktur->sudahDiposting()) {
                throw new GalatPembukuan("Dokumen {$faktur->nomor} belum diposting, sehingga belum bisa dibayar.");
            }

            if ($jumlah > $faktur->sisa() + 0.004) {
                throw new GalatPembukuan(
                    "Pembayaran untuk {$faktur->nomor} melebihi sisa tagihannya. "
                    .'Sisa Rp '.rupiah($faktur->sisa()).', dibayarkan Rp '.rupiah($jumlah).'.'
                );
            }

            PembayaranAlokasi::create([
                'pembayaran_id' => $bayar->id,
                'penjualan_id' => $faktur instanceof Penjualan ? $faktur->id : null,
                'pembelian_id' => $faktur instanceof Pembelian ? $faktur->id : null,
                'jumlah' => $jumlah,
            ]);

            $total = round($total + $jumlah, 2);
        }

        if ($total > (float) $bayar->jumlah + 0.004) {
            throw new GalatPembukuan(
                'Jumlah yang dialokasikan ke faktur (Rp '.rupiah($total).') '
                .'melebihi uang yang diterima (Rp '.rupiah($bayar->jumlah).').'
            );
        }
    }

    /**
     * Baris jurnal pembayaran.
     *
     * Bagian yang belum dialokasikan ke faktur mana pun dibukukan sebagai uang
     * muka: Pendapatan Diterima di Muka untuk penerimaan, atau Piutang Lain
     * untuk pengeluaran. Menolaknya justru memaksa kasir memalsukan alokasi,
     * dan uang muka pelanggan adalah keadaan yang sungguh-sungguh biasa.
     */
    private function barisJurnal(Pembayaran $bayar): array
    {
        $akunKas = $bayar->akunKas()->firstOrFail();
        $dialokasikan = round((float) $bayar->alokasi()->sum('jumlah'), 2);
        $sisa = round((float) $bayar->jumlah - $dialokasikan, 2);
        $baris = [];

        if ($bayar->arah === Pembayaran::MASUK) {
            $baris[] = [
                'akun_id' => $akunKas->akun_id,
                'debit' => (float) $bayar->jumlah,
                'keterangan' => 'Penerimaan '.$bayar->nomor,
            ];

            if ($dialokasikan > 0) {
                $baris[] = [
                    'akun_id' => Pengaturan::akun('akun_piutang')->id,
                    'kontak_id' => $bayar->kontak_id,
                    'kredit' => $dialokasikan,
                    'keterangan' => 'Pelunasan piutang',
                ];
            }

            if ($sisa > 0) {
                $baris[] = [
                    'akun_id' => $this->akunUangMuka('2-1501'),
                    'kontak_id' => $bayar->kontak_id,
                    'kredit' => $sisa,
                    'keterangan' => 'Uang muka pelanggan',
                ];
            }
        } else {
            if ($dialokasikan > 0) {
                $baris[] = [
                    'akun_id' => Pengaturan::akun('akun_utang')->id,
                    'kontak_id' => $bayar->kontak_id,
                    'debit' => $dialokasikan,
                    'keterangan' => 'Pelunasan utang',
                ];
            }

            if ($sisa > 0) {
                $baris[] = [
                    'akun_id' => $this->akunUangMuka('1-1302'),
                    'kontak_id' => $bayar->kontak_id,
                    'debit' => $sisa,
                    'keterangan' => 'Uang muka kepada pemasok',
                ];
            }

            $baris[] = [
                'akun_id' => $akunKas->akun_id,
                'kredit' => (float) $bayar->jumlah,
                'keterangan' => 'Pengeluaran '.$bayar->nomor,
            ];
        }

        return $baris;
    }

    private function akunUangMuka(string $kode): int
    {
        $akun = Akun::where('kode', $kode)->first();

        return $akun?->id ?? throw new GalatPembukuan(
            "Akun {$kode} untuk uang muka tidak ditemukan di bagan akun. "
            .'Alokasikan seluruh pembayaran ke faktur, atau buat akun tersebut lebih dahulu.'
        );
    }

    private function segarkanFaktur(Pembayaran $bayar): void
    {
        foreach ($bayar->alokasi()->get() as $a) {
            if ($a->penjualan_id) {
                $this->hitungUlangTerbayar(Penjualan::find($a->penjualan_id));
            }
            if ($a->pembelian_id) {
                $this->hitungUlangTerbayar(Pembelian::find($a->pembelian_id));
            }
        }
    }

    /**
     * Menghitung ulang kolom terbayar dari seluruh alokasi yang masih berlaku.
     *
     * Dihitung ulang, bukan ditambah-kurangi: begitu ada satu pembayaran yang
     * dibatalkan atau satu alokasi yang gagal tersimpan, penambahan bertahap
     * akan meleset dan tidak ada yang menyadarinya sampai daftar piutang
     * dibandingkan dengan buku besar.
     */
    private function hitungUlangTerbayar(Penjualan|Pembelian|null $faktur): void
    {
        if (! $faktur) {
            return;
        }

        $kolom = $faktur instanceof Penjualan ? 'penjualan_id' : 'pembelian_id';

        $jumlah = round((float) DB::connection('tenant')->table('pembayaran_alokasi as a')
            ->join('pembayaran as p', 'p.id', '=', 'a.pembayaran_id')
            ->where("a.{$kolom}", $faktur->id)
            ->where('p.status', Pembayaran::DIPOSTING)
            ->sum('a.jumlah'), 2);

        $faktur->forceFill(['terbayar' => $jumlah])->save();
    }
}
