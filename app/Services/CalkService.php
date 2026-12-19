<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\AsetTetap;
use App\Models\Barang;
use App\Models\CatatanCalk;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Models\Usaha;
use Illuminate\Support\Collection;

/**
 * Penyusun Catatan atas Laporan Keuangan.
 *
 * CALK adalah laporan ketiga yang diwajibkan SAK EMKM paragraf 3.9, sejajar
 * dengan Laporan Posisi Keuangan dan Laporan Laba Rugi — bukan lampiran
 * pelengkap. Paragraf 6.2 menuntut tiga isi: pernyataan kepatuhan pada SAK
 * EMKM, ikhtisar kebijakan akuntansi, dan rincian pos yang membantu pembacanya
 * memahami angka di kedua laporan lainnya.
 *
 * Rincian posnya dihitung dari buku besar, tidak disimpan. Catatan yang
 * menjelaskan sebuah pos harus selalu berjumlah sama dengan pos itu; kalau
 * rinciannya disimpan terpisah, cepat atau lambat keduanya akan berselisih
 * dan catatannya justru menyesatkan.
 *
 * Teks kebijakannya menyesuaikan diri dengan profil usaha: usaha jasa tidak
 * mendapat paragraf persediaan, dan yang belum PKP tidak mendapat paragraf
 * PPN. Kebijakan yang tertulis tetapi tidak dijalankan lebih buruk daripada
 * kebijakan yang tidak tertulis.
 */
class CalkService
{
    public function __construct(
        private BukuBesarService $bukuBesar,
        private LaporanService $laporan,
        private PersediaanService $persediaan,
    ) {}

    /**
     * Menyusun seluruh isi CALK untuk suatu rentang.
     *
     * @return array{identitas:array,kebijakan:Collection,rincian:Collection,tambahan:Collection}
     */
    public function susun(string $dari, string $sampai): array
    {
        return [
            'identitas' => $this->identitas(),
            'kebijakan' => $this->kebijakan(),
            'rincian' => $this->rincian($dari, $sampai),
            'tambahan' => CatatanCalk::tambahan()->get(),
        ];
    }

    /**
     * Keterangan umum entitas.
     *
     * SAK EMKM paragraf 6.4 menuntut pengungkapan bentuk hukum, tempat
     * kedudukan, dan keterangan tentang kegiatan usahanya.
     */
    public function identitas(): array
    {
        $usaha = usaha_aktif();

        return [
            'nama' => $usaha->nama,
            'bentuk_badan' => Usaha::BENTUK_BADAN[$usaha->bentuk_badan] ?? $usaha->bentuk_badan,
            'pemilik' => $usaha->nama_pemilik,
            'bidang' => $usaha->bidang ?: (Usaha::JENIS[$usaha->jenis_usaha] ?? '-'),
            'alamat' => collect([$usaha->alamat, $usaha->kota, $usaha->provinsi, $usaha->kode_pos])
                ->filter()->join(', ') ?: null,
            'telepon' => $usaha->telepon,
            'npwp' => $usaha->npwp,
            'nib' => $usaha->nib,
            'pkp' => $usaha->memungutPpn(),
            'pkp_sejak' => $usaha->pkp_sejak,
        ];
    }

    /**
     * Ikhtisar kebijakan akuntansi.
     *
     * Teks bawaannya ada di sini, bukan ditanam ke basis data tiap usaha.
     * Dengan begitu perbaikan kalimatnya sampai ke semua usaha yang sudah
     * terdaftar; yang ingin berbeda menyimpan penggantinya di catatan_calk.
     *
     * @return Collection<int,object{kunci:string,judul:string,isi:string,diubah:bool}>
     */
    public function kebijakan(): Collection
    {
        $usaha = usaha_aktif();
        $pengganti = CatatanCalk::whereNotNull('kunci')->get()->keyBy('kunci');

        $bagian = [
            'pernyataan_kepatuhan' => [
                'Pernyataan Kepatuhan',
                'Laporan keuangan disusun sesuai dengan Standar Akuntansi Keuangan Entitas Mikro, Kecil, '
                .'dan Menengah (SAK EMKM) yang diterbitkan Ikatan Akuntan Indonesia dan berlaku efektif '
                .'sejak 1 Januari 2018.',
            ],

            'dasar_penyusunan' => [
                'Dasar Penyusunan',
                'Laporan keuangan disusun atas dasar akrual: transaksi diakui pada saat terjadinya, bukan '
                .'pada saat kas diterima atau dibayarkan. Dasar pengukurannya adalah biaya historis. '
                .'Laporan keuangan disusun dengan asumsi kelangsungan usaha, dan disajikan dalam Rupiah '
                .'sebagai mata uang fungsional maupun mata uang penyajian.',
            ],

            'kas' => [
                'Kas dan Setara Kas',
                'Kas dan setara kas meliputi uang tunai yang dipegang usaha serta saldo pada rekening bank '
                .'dan dompet digital yang dapat digunakan sewaktu-waktu tanpa pembatasan.',
            ],

            'piutang' => [
                'Piutang Usaha',
                'Piutang usaha diakui sebesar jumlah yang tercantum pada faktur penjualan kredit dan '
                .'disajikan sebesar sisa yang belum diterima pembayarannya.',
            ],
        ];

        if ($usaha?->pakaiPersediaan()) {
            $bagian['persediaan'] = [
                'Persediaan',
                'Persediaan diukur pada biaya perolehan, yang mencakup harga beli, biaya pembelian, dan '
                .'biaya pengangkutan sampai persediaan berada dalam kondisi siap dijual. Biaya perolehan '
                .'ditentukan dengan rumus biaya rata-rata tertimbang yang diperbarui setiap kali persediaan '
                .'diterima. Beban pokok penjualan diakui pada saat barang diserahkan kepada pembeli.',
            ];
        }

        $bagian['aset_tetap'] = [
            'Aset Tetap',
            'Aset tetap diukur pada biaya perolehan dikurangi akumulasi penyusutan. Penyusutan dihitung '
            .'dengan metode garis lurus selama umur manfaat yang diperkirakan, dimulai pada bulan berikutnya '
            .'setelah aset diperoleh. Aset yang dilepas dikeluarkan dari laporan posisi keuangan, dan '
            .'selisih antara hasil pelepasan dan nilai tercatatnya diakui sebagai pendapatan atau beban '
            .'di luar usaha.',
        ];

        $bagian['pendapatan'] = [
            'Pengakuan Pendapatan dan Beban',
            'Pendapatan penjualan barang diakui pada saat barang diserahkan kepada pembeli, dan pendapatan '
            .'jasa diakui pada saat jasa diberikan. Retur dan potongan penjualan disajikan sebagai '
            .'pengurang pendapatan. Beban diakui pada saat terjadinya.',
        ];

        $bagian['pajak'] = [
            'Pajak Penghasilan',
            $usaha?->skema_pajak === 'pph_final'
                ? 'Penghasilan usaha dikenai Pajak Penghasilan yang bersifat final sebesar '
                    .rtrim(rtrim(number_format((float) $usaha->tarif_pph_final, 2, ',', '.'), '0'), ',')
                    .'% dari peredaran bruto setiap bulan, sesuai Peraturan Pemerintah Nomor 55 Tahun 2022. '
                    .($usaha->orangPribadi()
                        ? 'Sebagai wajib pajak orang pribadi, peredaran bruto sampai dengan Rp500.000.000 '
                          .'dalam satu tahun pajak tidak dikenai Pajak Penghasilan sebagaimana diatur Pasal 60 '
                          .'ayat (2) peraturan tersebut. '
                        : '')
                    .'Karena bersifat final, beban pajak tersebut tidak menimbulkan aset maupun liabilitas '
                    .'pajak tangguhan.'
                : 'Pajak penghasilan dihitung atas penghasilan kena pajak menurut ketentuan perpajakan '
                    .'yang berlaku.',
        ];

        if ($usaha?->memungutPpn()) {
            $bagian['ppn'] = [
                'Pajak Pertambahan Nilai',
                'Usaha telah dikukuhkan sebagai Pengusaha Kena Pajak. Pajak Pertambahan Nilai dipungut atas '
                .'penyerahan barang dan jasa kena pajak dengan tarif '
                .rtrim(rtrim(number_format((float) $usaha->tarif_ppn, 2, ',', '.'), '0'), ',')
                .'%. PPN Masukan yang dapat dikreditkan disajikan sebagai aset, dan PPN Keluaran yang belum '
                .'disetor disajikan sebagai liabilitas.',
            ];
        }

        return collect($bagian)->map(function (array $baku, string $kunci) use ($pengganti) {
            $ganti = $pengganti->get($kunci);

            return (object) [
                'kunci' => $kunci,
                'judul' => $ganti?->judul ?: $baku[0],
                'isi' => $ganti?->isi ?: $baku[1],
                'diubah' => $ganti !== null,
                'baku_judul' => $baku[0],
                'baku_isi' => $baku[1],
            ];
        })->values();
    }

    /**
     * Rincian pos, bernomor urut.
     *
     * Hanya pos yang berisi yang ditampilkan. CALK yang memuat "Persediaan:
     * nihil" pada usaha jasa hanya menambah halaman tanpa menambah keterangan.
     *
     * @return Collection<int,object>
     */
    public function rincian(string $dari, string $sampai): Collection
    {
        $pos = collect([
            $this->posKas($sampai),
            $this->posPiutang($sampai),
            $this->posPersediaan($sampai),
            $this->posAsetTetap($sampai),
            $this->posUtang($sampai),
            $this->posEkuitas($dari, $sampai),
            $this->posLabaRugi('pendapatan', 'Pendapatan', $dari, $sampai),
            $this->posLabaRugi('beban_pokok', 'Beban Pokok Penjualan', $dari, $sampai),
            $this->posLabaRugi('beban', 'Beban Operasional', $dari, $sampai),
            $this->posLabaRugi(['pendapatan_lain', 'beban_lain'], 'Pendapatan dan Beban di Luar Usaha', $dari, $sampai),
            $this->posLabaRugi('pajak', 'Beban Pajak Penghasilan', $dari, $sampai),
        ])->filter()->values();

        // Penomoran diberikan setelah pos kosong disingkirkan, supaya tidak ada
        // nomor catatan yang melompat tanpa keterangan.
        return $pos->map(function ($p, $i) {
            $p->nomor = $i + 1;

            return $p;
        });
    }

    // ------------------------------------------------------------ pos rincian

    private function posKas(string $sampai): ?object
    {
        $kas = AkunKas::with('akun')->orderByDesc('utama')->orderBy('nama')->get();
        $saldo = $this->bukuBesar->saldoBanyak($kas->pluck('akun_id')->all(), $sampai);

        $baris = $kas->map(fn ($k) => (object) [
            'nama' => $k->label(),
            'keterangan' => AkunKas::JENIS[$k->jenis] ?? $k->jenis,
            'nilai' => $saldo[$k->akun_id] ?? 0.0,
        ])->filter(fn ($b) => $b->nilai != 0.0)->values();

        return $this->pos('Kas dan Setara Kas', $baris, ['Tempat penyimpanan', 'Jenis']);
    }

    private function posPiutang(string $sampai): ?object
    {
        $baris = Penjualan::diposting()
            ->where('cara_bayar', Penjualan::KREDIT)
            ->whereDate('tanggal', '<=', $sampai)
            ->with('kontak')
            ->get()
            ->groupBy(fn ($f) => $f->kontak?->nama ?? 'Tanpa nama')
            ->map(fn ($grup, $nama) => (object) [
                'nama' => $nama,
                'keterangan' => $grup->count().' faktur',
                'nilai' => round($grup->sum(fn ($f) => $f->sisa()), 2),
            ])
            ->filter(fn ($b) => $b->nilai > 0)
            ->sortByDesc('nilai')
            ->values();

        return $this->pos('Piutang Usaha', $baris, ['Pelanggan', 'Jumlah faktur']);
    }

    private function posPersediaan(string $sampai): ?object
    {
        $baris = Barang::berstok()
            ->where('nilai_persediaan', '!=', 0)
            ->orderBy('kode')
            ->get()
            ->map(fn ($b) => (object) [
                'nama' => $b->nama,
                'keterangan' => qty($b->stok).' '.$b->satuan.' @ Rp '.rupiah($b->hpp_rata2, 0),
                'nilai' => (float) $b->nilai_persediaan,
            ])
            ->values();

        return $this->pos('Persediaan', $baris, ['Barang', 'Kuantitas dan biaya rata-rata']);
    }

    private function posAsetTetap(string $sampai): ?object
    {
        $aset = AsetTetap::where('status', AsetTetap::AKTIF)
            ->whereDate('tanggal_perolehan', '<=', $sampai)
            ->orderBy('kode')
            ->get();

        if ($aset->isEmpty()) {
            return null;
        }

        // Aset tetap disajikan tiga kolom — perolehan, akumulasi, nilai buku —
        // karena nilai bukunya saja tidak menjelaskan berapa yang sudah habis
        // masa manfaatnya, dan itulah yang ingin diketahui pembaca.
        $baris = $aset->map(fn ($a) => (object) [
            'nama' => $a->nama,
            'keterangan' => $a->kategori ?: '-',
            'perolehan' => (float) $a->harga_perolehan,
            'akumulasi' => (float) $a->akumulasi,
            'nilai' => $a->nilaiBuku(),
        ])->values();

        return (object) [
            'judul' => 'Aset Tetap',
            'kolom' => ['Aset', 'Kelompok'],
            'baris' => $baris,
            'total' => round($baris->sum('nilai'), 2),
            'bentuk' => 'aset_tetap',
            'total_perolehan' => round($baris->sum('perolehan'), 2),
            'total_akumulasi' => round($baris->sum('akumulasi'), 2),
        ];
    }

    private function posUtang(string $sampai): ?object
    {
        $baris = Pembelian::diposting()
            ->where('cara_bayar', Pembelian::KREDIT)
            ->whereDate('tanggal', '<=', $sampai)
            ->with('kontak')
            ->get()
            ->groupBy(fn ($t) => $t->kontak?->nama ?? 'Tanpa nama')
            ->map(fn ($grup, $nama) => (object) [
                'nama' => $nama,
                'keterangan' => $grup->count().' tagihan',
                'nilai' => round($grup->sum(fn ($t) => $t->sisa()), 2),
            ])
            ->filter(fn ($b) => $b->nilai > 0)
            ->sortByDesc('nilai')
            ->values();

        return $this->pos('Utang Usaha', $baris, ['Pemasok', 'Jumlah tagihan']);
    }

    private function posEkuitas(string $dari, string $sampai): ?object
    {
        $akun = Akun::detail()->kelompok('ekuitas')->orderBy('kode')->get();
        $saldo = $this->bukuBesar->saldoBanyak($akun->pluck('id')->all(), $sampai);

        $baris = $akun->map(fn (Akun $a) => (object) [
            'nama' => $a->nama,
            'keterangan' => $a->nama_awam ?: '',
            'nilai' => $a->nilaiLaporan($saldo[$a->id] ?? 0.0),
        ])->filter(fn ($b) => $b->nilai != 0.0)->values();

        // Laba tahun berjalan belum ada di akun mana pun sampai tahun buku
        // ditutup, sehingga harus ditambahkan sendiri — persis seperti pada
        // Laporan Posisi Keuangan yang catatan ini jelaskan.
        $laba = $this->laporan->labaBerjalan($sampai);

        if ($laba != 0.0) {
            $baris->push((object) [
                'nama' => 'Laba (rugi) tahun berjalan',
                'keterangan' => 'Belum ditutup ke Saldo Laba',
                'nilai' => $laba,
            ]);
        }

        return $this->pos('Ekuitas', $baris, ['Pos', 'Keterangan']);
    }

    private function posLabaRugi(string|array $kelompok, string $judul, string $dari, string $sampai): ?object
    {
        $akun = Akun::detail()->kelompok($kelompok)->orderBy('kode')->get();
        $saldo = $this->bukuBesar->saldoBanyak($akun->pluck('id')->all(), $sampai, $dari);

        $baris = $akun->map(fn (Akun $a) => (object) [
            'nama' => $a->nama,
            'keterangan' => $a->kontra ? 'Pengurang' : '',
            'nilai' => $a->nilaiLaporan($saldo[$a->id] ?? 0.0),
        ])->filter(fn ($b) => $b->nilai != 0.0)->values();

        return $this->pos($judul, $baris, ['Akun', '']);
    }

    /** Membungkus sebuah pos; mengembalikan null bila tidak ada isinya. */
    private function pos(string $judul, Collection $baris, array $kolom): ?object
    {
        if ($baris->isEmpty()) {
            return null;
        }

        return (object) [
            'judul' => $judul,
            'kolom' => $kolom,
            'baris' => $baris,
            'total' => round($baris->sum('nilai'), 2),
            'bentuk' => 'biasa',
        ];
    }

    // -------------------------------------------------------- catatan naratif

    /** Menyimpan pengganti sebuah bagian baku, atau menghapusnya bila dikosongkan. */
    public function simpanKebijakan(string $kunci, ?string $judul, ?string $isi): void
    {
        if (blank($isi)) {
            CatatanCalk::where('kunci', $kunci)->delete();

            return;
        }

        CatatanCalk::updateOrCreate(
            ['kunci' => $kunci],
            ['judul' => $judul ?: $kunci, 'isi' => $isi, 'diubah_oleh' => auth()->id()],
        );
    }

    public function simpanTambahan(array $catatan): void
    {
        CatatanCalk::whereNull('kunci')->delete();

        foreach (array_values($catatan) as $i => $c) {
            if (blank($c['judul'] ?? null) || blank($c['isi'] ?? null)) {
                continue;
            }

            CatatanCalk::create([
                'kunci' => null,
                'judul' => $c['judul'],
                'isi' => $c['isi'],
                'urutan' => $i,
                'diubah_oleh' => auth()->id(),
            ]);
        }
    }
}
