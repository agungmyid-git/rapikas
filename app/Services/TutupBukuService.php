<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\Pengaturan;
use App\Models\Periode;
use App\Models\TahunBuku;
use App\Services\Exceptions\GalatPembukuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Menutup periode dan tahun buku.
 *
 * Menutup periode hanya mengunci: jurnal bertanggal di dalamnya tidak bisa lagi
 * dibuat, diubah, atau dibatalkan. Tidak ada angka yang berpindah.
 *
 * Menutup tahun buku memindahkan angka. Seluruh saldo pendapatan dan beban
 * dipindahkan ke Saldo Laba lewat akun perantara Ikhtisar Laba Rugi, sehingga
 * tahun berikutnya dimulai dari nol untuk akun laba rugi dan meneruskan saldo
 * untuk akun neraca. Tanpa jurnal penutup, laba tahun lalu ikut terhitung lagi
 * di tahun ini.
 */
class TutupBukuService
{
    public function __construct(
        private JurnalService $jurnal,
        private BukuBesarService $bukuBesar,
        private LaporanService $laporan,
        private PencatatAktivitas $pencatat,
    ) {}

    /**
     * Menutup satu periode bulanan.
     *
     * Periode sebelumnya harus sudah ditutup lebih dahulu. Menutup Maret sambil
     * membiarkan Februari terbuka menghasilkan laporan Maret yang masih bisa
     * berubah lewat jurnal bertanggal Februari.
     */
    public function tutupPeriode(Periode $periode): Periode
    {
        if (! $periode->terbuka()) {
            throw new GalatPembukuan("Periode {$periode->nama} sudah ditutup.");
        }

        $sebelumnya = $periode->sebelumnya();

        if ($sebelumnya && $sebelumnya->terbuka()) {
            throw new GalatPembukuan(
                "Tutuplah {$sebelumnya->nama} lebih dahulu. Menutup bulan yang lebih baru sementara bulan "
                .'sebelumnya masih terbuka membuat laporannya tetap bisa berubah.'
            );
        }

        $draf = Jurnal::where('status', Jurnal::DRAF)
            ->whereBetween('tanggal', [$periode->tanggal_mulai, $periode->tanggal_selesai])
            ->count();

        if ($draf > 0) {
            throw new GalatPembukuan(
                "Masih ada {$draf} jurnal berstatus draf pada {$periode->nama}. "
                .'Posting atau hapuslah lebih dahulu — draf yang tertinggal tidak akan pernah masuk laporan.'
            );
        }

        $selisih = $this->bukuBesar->selisihBukuBesar($periode->tanggal_selesai->toDateString());

        if ($selisih != 0.0) {
            throw new GalatPembukuan(
                'Buku besar belum seimbang: selisih debit dan kredit Rp '.rupiah(abs($selisih)).'. '
                .'Jalankan pemeriksaan lebih dahulu sebelum menutup periode.'
            );
        }

        $periode->update([
            'status' => Periode::DITUTUP,
            'ditutup_at' => now(),
            'ditutup_oleh' => Auth::id(),
        ]);

        $this->pencatat->catat('diubah', "Menutup periode {$periode->nama}", $periode);

        return $periode;
    }

    /**
     * Membuka kembali periode yang sudah ditutup.
     *
     * Boleh, tetapi tidak diam-diam: dicatat di jejak aktivitas berikut siapa
     * yang membukanya. Laporan yang sudah diserahkan bisa berubah sesudah ini,
     * dan yang menyerahkannya perlu tahu.
     */
    public function bukaPeriode(Periode $periode, string $alasan): Periode
    {
        if ($periode->terbuka()) {
            throw new GalatPembukuan("Periode {$periode->nama} memang sedang terbuka.");
        }

        if (! $periode->tahunBuku->terbuka()) {
            throw new GalatPembukuan(
                "Tahun buku {$periode->tahunBuku->nama} sudah ditutup. Batalkan jurnal penutupnya lebih dahulu."
            );
        }

        if (trim($alasan) === '') {
            throw new GalatPembukuan('Membuka kembali periode harus disertai alasan tertulis.');
        }

        $periode->update(['status' => Periode::TERBUKA, 'ditutup_at' => null, 'ditutup_oleh' => null]);

        $this->pencatat->catat('diubah', "Membuka kembali periode {$periode->nama}: {$alasan}", $periode);

        return $periode;
    }

    /**
     * Menutup tahun buku dan membentuk jurnal penutup.
     *
     * Tiga langkah baku:
     *   1. Saldo pendapatan dipindahkan ke Ikhtisar Laba Rugi
     *   2. Saldo beban dipindahkan ke Ikhtisar Laba Rugi
     *   3. Saldo Ikhtisar Laba Rugi dipindahkan ke Saldo Laba
     *
     * Ketiganya dijadikan satu bukti jurnal. Prive juga ditutup ke Saldo Laba,
     * sebab pengambilan pemilik mengurangi haknya atas usaha.
     */
    public function tutupTahun(TahunBuku $tahun): TahunBuku
    {
        if (! $tahun->terbuka()) {
            throw new GalatPembukuan("Tahun buku {$tahun->nama} sudah ditutup.");
        }

        $masihTerbuka = $tahun->periode()->where('status', Periode::TERBUKA)->count();

        if ($masihTerbuka > 0) {
            throw new GalatPembukuan(
                "Masih ada {$masihTerbuka} periode yang belum ditutup pada tahun buku {$tahun->nama}."
            );
        }

        $akhir = $tahun->tanggal_selesai->toDateString();
        $awal = $tahun->tanggal_mulai->toDateString();

        return DB::connection('tenant')->transaction(function () use ($tahun, $awal, $akhir) {
            $ikhtisar = Pengaturan::akun('akun_ikhtisar');
            $saldoLaba = Pengaturan::akun('akun_saldo_laba');
            $prive = Pengaturan::akun('akun_prive');

            $baris = [];
            $totalPendapatan = 0.0;
            $totalBeban = 0.0;

            $akun = Akun::detail()->labaRugi()->orderBy('kode')->get();
            $saldo = $this->bukuBesar->saldoBanyak($akun->pluck('id')->all(), $akhir, $awal);

            foreach ($akun as $a) {
                $nilai = $saldo[$a->id] ?? 0.0;

                if ($nilai == 0.0) {
                    continue;
                }

                // Menutup sebuah akun berarti membalik saldonya sendiri: akun
                // bersaldo kredit ditutup dengan debit sebesar saldonya, dan
                // sebaliknya. Akun kontra ikut terbawa dengan sendirinya karena
                // saldo normalnya memang berlawanan.
                $baris[] = $a->bersaldoDebit()
                    ? ['akun_id' => $a->id, 'kredit' => abs($nilai), 'keterangan' => 'Menutup '.$a->nama]
                    : ['akun_id' => $a->id, 'debit' => abs($nilai), 'keterangan' => 'Menutup '.$a->nama];

                $lawan = $a->nilaiLaporan($nilai);

                if (in_array($a->kelompok, ['pendapatan', 'pendapatan_lain'], true)) {
                    $totalPendapatan = round($totalPendapatan + $lawan, 2);
                } else {
                    $totalBeban = round($totalBeban + $lawan, 2);
                }
            }

            if ($baris === []) {
                throw new GalatPembukuan(
                    "Tidak ada saldo pendapatan maupun beban pada tahun buku {$tahun->nama}, "
                    .'sehingga tidak ada yang perlu ditutup.'
                );
            }

            $laba = round($totalPendapatan - $totalBeban, 2);

            // Sisi lawan seluruh penutupan di atas: Ikhtisar Laba Rugi.
            $baris[] = $laba >= 0
                ? ['akun_id' => $ikhtisar->id, 'kredit' => abs($laba), 'keterangan' => 'Laba tahun berjalan']
                : ['akun_id' => $ikhtisar->id, 'debit' => abs($laba), 'keterangan' => 'Rugi tahun berjalan'];

            // Lalu Ikhtisar Laba Rugi ditutup ke Saldo Laba.
            $baris[] = $laba >= 0
                ? ['akun_id' => $ikhtisar->id, 'debit' => abs($laba), 'keterangan' => 'Memindahkan ke Saldo Laba']
                : ['akun_id' => $ikhtisar->id, 'kredit' => abs($laba), 'keterangan' => 'Memindahkan ke Saldo Laba'];

            $baris[] = $laba >= 0
                ? ['akun_id' => $saldoLaba->id, 'kredit' => abs($laba), 'keterangan' => 'Laba tahun '.$tahun->nama]
                : ['akun_id' => $saldoLaba->id, 'debit' => abs($laba), 'keterangan' => 'Rugi tahun '.$tahun->nama];

            // Prive bukan beban dan tidak masuk laba rugi, tetapi tetap ditutup
            // ke Saldo Laba: pengambilan pemilik mengurangi haknya atas usaha.
            $saldoPrive = $this->bukuBesar->saldo($prive->id, $akhir, $awal);

            if ($saldoPrive != 0.0) {
                $baris[] = ['akun_id' => $saldoLaba->id, 'debit' => abs($saldoPrive), 'keterangan' => 'Menutup prive'];
                $baris[] = ['akun_id' => $prive->id, 'kredit' => abs($saldoPrive), 'keterangan' => 'Menutup prive'];
            }

            // Periode Desember dibuka sesaat supaya jurnal penutup bertanggal
            // akhir tahun bisa masuk, lalu ditutup lagi. Ini satu-satunya jurnal
            // yang boleh melewati periode tertutup, dan hanya lewat jalan ini.
            $desember = Periode::untukTanggal($akhir);
            $desember?->update(['status' => Periode::TERBUKA]);

            try {
                $jurnal = $this->jurnal->buatDanPosting([
                    'tanggal' => $akhir,
                    'jenis' => 'penutup',
                    'keterangan' => 'Jurnal penutup tahun buku '.$tahun->nama,
                ], $baris);
            } finally {
                $desember?->update(['status' => Periode::DITUTUP]);
            }

            $tahun->update([
                'status' => TahunBuku::DITUTUP,
                'ditutup_at' => now(),
                'ditutup_oleh' => Auth::id(),
            ]);

            $this->pencatat->catat(
                'diubah',
                "Menutup tahun buku {$tahun->nama}. ".($laba >= 0 ? 'Laba' : 'Rugi').' Rp '.rupiah(abs($laba))
                .' dipindahkan ke Saldo Laba lewat jurnal '.$jurnal->nomor,
                $tahun,
            );

            return $tahun->fresh();
        });
    }

    /** Membuka tahun buku baru beserta dua belas periodenya. */
    public function bukaTahun(int $tahun): TahunBuku
    {
        if (TahunBuku::where('nama', (string) $tahun)->exists()) {
            throw new GalatPembukuan("Tahun buku {$tahun} sudah ada.");
        }

        return DB::connection('tenant')->transaction(function () use ($tahun) {
            // Hanya satu tahun buku yang aktif; yang aktif menentukan bawaan
            // tanggal di seluruh formulir.
            TahunBuku::where('aktif', true)->update(['aktif' => false]);

            $tb = TahunBuku::create([
                'nama' => (string) $tahun,
                'tanggal_mulai' => Carbon::create($tahun, 1, 1)->toDateString(),
                'tanggal_selesai' => Carbon::create($tahun, 12, 31)->toDateString(),
                'status' => TahunBuku::TERBUKA,
                'aktif' => true,
            ]);

            for ($bulan = 1; $bulan <= 12; $bulan++) {
                $awal = Carbon::create($tahun, $bulan, 1);

                Periode::create([
                    'tahun_buku_id' => $tb->id,
                    'bulan' => $bulan,
                    'nama' => nama_bulan($bulan).' '.$tahun,
                    'tanggal_mulai' => $awal->toDateString(),
                    'tanggal_selesai' => $awal->copy()->endOfMonth()->toDateString(),
                    'status' => Periode::TERBUKA,
                ]);
            }

            $this->pencatat->catat('dibuat', "Membuka tahun buku {$tahun}", $tb);

            return $tb;
        });
    }
}
