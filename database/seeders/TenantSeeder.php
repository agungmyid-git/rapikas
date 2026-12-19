<?php

namespace Database\Seeders;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Pengaturan;
use App\Models\Periode;
use App\Models\TahunBuku;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Isi awal pembukuan sebuah UMKM.
 *
 * Bagan akun di bawah disusun untuk usaha dagang kecil dan sengaja dibuat
 * pendek. Bagan akun bawaan yang terlalu rinci justru menyulitkan: pemilik
 * warung yang dihadapkan pada dua ratus akun akan memilih yang salah, dan
 * kesalahan pilihan akun jauh lebih sukar ditemukan daripada akun yang kurang.
 * Akun tambahan bisa dibuat sendiri kapan saja.
 *
 * Kode akun memakai bentuk G-SNNN: golongan, subgolongan, nomor urut. Nomor
 * yang berjarak (1101, 1102, ...) menyisakan ruang untuk menyisipkan akun baru
 * tanpa harus menomori ulang seluruh bagan.
 */
class TenantSeeder extends Seeder
{
    public function run(): void
    {
        $this->bagunAkun();
        $this->tunjukAkunBawaan();
        $this->bukaTahunBuku();
        $this->siapkanKas();
    }

    /**
     * Bagan akun bawaan.
     *
     * Susunannya: kode, nama, kelompok, subkelompok, saldo normal, detail?,
     * kontra?, dan nama sehari-hari yang ditampilkan sebagai penjelasan.
     */
    private function bagunAkun(): void
    {
        $bagan = [
            // ------------------------------------------------------------ ASET
            ['1', 'ASET', 'aset', null, 'D', false, false, null],
            ['1-1', 'Aset Lancar', 'aset', 'aset_lancar', 'D', false, false, 'Harta yang cepat menjadi uang'],
            ['1-1101', 'Kas', 'aset', 'aset_lancar', 'D', true, false, 'Uang tunai di laci atau brankas'],
            ['1-1102', 'Kas Kecil', 'aset', 'aset_lancar', 'D', true, false, 'Uang untuk keperluan kecil sehari-hari'],
            ['1-1201', 'Bank', 'aset', 'aset_lancar', 'D', true, false, 'Saldo di rekening bank'],
            ['1-1202', 'Dompet Digital', 'aset', 'aset_lancar', 'D', true, false, 'Saldo QRIS, e-wallet, dan sejenisnya'],
            ['1-1301', 'Piutang Usaha', 'aset', 'aset_lancar', 'D', true, false, 'Uang yang belum dibayar pelanggan'],
            ['1-1302', 'Piutang Lain-lain', 'aset', 'aset_lancar', 'D', true, false, 'Pinjaman kepada karyawan dan sejenisnya'],
            ['1-1401', 'Persediaan Barang Dagang', 'aset', 'aset_lancar', 'D', true, false, 'Nilai barang yang masih di gudang atau rak'],
            ['1-1501', 'Perlengkapan', 'aset', 'aset_lancar', 'D', true, false, 'Kantong plastik, nota, alat tulis'],
            ['1-1502', 'Beban Dibayar di Muka', 'aset', 'aset_lancar', 'D', true, false, 'Sewa atau asuransi yang sudah dibayar untuk bulan-bulan berikutnya'],
            ['1-1601', 'PPN Masukan', 'aset', 'aset_lancar', 'D', true, false, 'PPN yang dibayar saat membeli, bagi usaha berstatus PKP'],

            ['1-2', 'Aset Tetap', 'aset', 'aset_tetap', 'D', false, false, 'Harta yang dipakai bertahun-tahun'],
            ['1-2101', 'Peralatan', 'aset', 'aset_tetap', 'D', true, false, 'Etalase, kulkas, komputer, mesin'],
            ['1-2102', 'Akumulasi Penyusutan Peralatan', 'aset', 'aset_tetap', 'K', true, true, 'Bagian nilai peralatan yang sudah menyusut'],
            ['1-2201', 'Kendaraan', 'aset', 'aset_tetap', 'D', true, false, 'Motor atau mobil milik usaha'],
            ['1-2202', 'Akumulasi Penyusutan Kendaraan', 'aset', 'aset_tetap', 'K', true, true, null],
            ['1-2301', 'Bangunan', 'aset', 'aset_tetap', 'D', true, false, null],
            ['1-2302', 'Akumulasi Penyusutan Bangunan', 'aset', 'aset_tetap', 'K', true, true, null],
            ['1-2401', 'Tanah', 'aset', 'aset_tetap', 'D', true, false, 'Tanah tidak disusutkan'],

            // ------------------------------------------------------- KEWAJIBAN
            ['2', 'KEWAJIBAN', 'kewajiban', null, 'K', false, false, null],
            ['2-1', 'Kewajiban Jangka Pendek', 'kewajiban', 'kewajiban_pendek', 'K', false, false, 'Utang yang jatuh tempo dalam setahun'],
            ['2-1101', 'Utang Usaha', 'kewajiban', 'kewajiban_pendek', 'K', true, false, 'Barang sudah diterima, belum dibayar ke pemasok'],
            ['2-1201', 'Utang Bank Jangka Pendek', 'kewajiban', 'kewajiban_pendek', 'K', true, false, null],
            ['2-1301', 'Utang Pajak', 'kewajiban', 'kewajiban_pendek', 'K', true, false, 'Pajak yang sudah dihitung tetapi belum disetor'],
            ['2-1302', 'PPN Keluaran', 'kewajiban', 'kewajiban_pendek', 'K', true, false, 'PPN yang dipungut dari pembeli, bagi usaha berstatus PKP'],
            ['2-1401', 'Utang Gaji', 'kewajiban', 'kewajiban_pendek', 'K', true, false, null],
            ['2-1501', 'Pendapatan Diterima di Muka', 'kewajiban', 'kewajiban_pendek', 'K', true, false, 'Uang muka pelanggan atas barang yang belum diserahkan'],
            ['2-2', 'Kewajiban Jangka Panjang', 'kewajiban', 'kewajiban_panjang', 'K', false, false, null],
            ['2-2101', 'Utang Bank Jangka Panjang', 'kewajiban', 'kewajiban_panjang', 'K', true, false, 'KUR dan kredit lain di atas satu tahun'],

            // ---------------------------------------------------------- EKUITAS
            ['3', 'EKUITAS', 'ekuitas', 'ekuitas', 'K', false, false, 'Hak pemilik atas usaha'],
            ['3-1101', 'Modal Pemilik', 'ekuitas', 'ekuitas', 'K', true, false, 'Uang atau barang yang disetor pemilik ke usaha'],
            ['3-1201', 'Prive', 'ekuitas', 'ekuitas', 'D', true, true, 'Uang usaha yang diambil pemilik untuk keperluan pribadi'],
            ['3-1301', 'Saldo Laba', 'ekuitas', 'ekuitas', 'K', true, false, 'Kumpulan laba tahun-tahun sebelumnya yang tidak diambil'],
            ['3-1401', 'Ikhtisar Laba Rugi', 'ekuitas', 'ekuitas', 'K', true, false, 'Akun sementara, hanya dipakai saat tutup buku'],

            // ------------------------------------------------------- PENDAPATAN
            ['4', 'PENDAPATAN', 'pendapatan', 'penjualan', 'K', false, false, null],
            ['4-1101', 'Penjualan', 'pendapatan', 'penjualan', 'K', true, false, 'Hasil penjualan barang'],
            ['4-1102', 'Retur Penjualan', 'pendapatan', 'penjualan', 'D', true, true, 'Barang yang dikembalikan pelanggan'],
            ['4-1103', 'Potongan Penjualan', 'pendapatan', 'penjualan', 'D', true, true, 'Diskon yang diberikan kepada pelanggan'],
            ['4-1201', 'Pendapatan Jasa', 'pendapatan', 'penjualan', 'K', true, false, 'Hasil dari jasa yang dikerjakan'],

            // -------------------------------------------- BEBAN POKOK PENJUALAN
            ['5', 'BEBAN POKOK PENJUALAN', 'beban_pokok', 'hpp', 'D', false, false, null],
            ['5-1101', 'Harga Pokok Penjualan', 'beban_pokok', 'hpp', 'D', true, false, 'Modal barang yang terjual'],
            ['5-1201', 'Ongkos Angkut Pembelian', 'beban_pokok', 'hpp', 'D', true, false, 'Ongkos kirim saat membeli barang'],
            ['5-1301', 'Potongan Pembelian', 'beban_pokok', 'hpp', 'K', true, true, 'Diskon yang diterima dari pemasok'],

            // ------------------------------------------------ BEBAN OPERASIONAL
            ['6', 'BEBAN OPERASIONAL', 'beban', 'operasional', 'D', false, false, 'Biaya menjalankan usaha sehari-hari'],
            ['6-1101', 'Beban Gaji dan Upah', 'beban', 'operasional', 'D', true, false, null],
            ['6-1102', 'Beban Sewa', 'beban', 'operasional', 'D', true, false, 'Sewa kios, lapak, atau ruko'],
            ['6-1103', 'Beban Listrik, Air, dan Telepon', 'beban', 'operasional', 'D', true, false, null],
            ['6-1104', 'Beban Perlengkapan', 'beban', 'operasional', 'D', true, false, 'Kantong plastik, nota, alat tulis yang habis dipakai'],
            ['6-1105', 'Beban Penyusutan', 'beban', 'operasional', 'D', true, false, 'Nilai peralatan yang berkurang karena dipakai'],
            ['6-1106', 'Beban Pemasaran dan Iklan', 'beban', 'operasional', 'D', true, false, null],
            ['6-1107', 'Beban Transportasi dan Pengiriman', 'beban', 'operasional', 'D', true, false, null],
            ['6-1108', 'Beban Administrasi Bank', 'beban', 'operasional', 'D', true, false, 'Biaya admin bulanan dan biaya transfer'],
            ['6-1109', 'Beban Pemeliharaan dan Perbaikan', 'beban', 'operasional', 'D', true, false, null],
            ['6-1110', 'Beban Retribusi dan Perizinan', 'beban', 'operasional', 'D', true, false, 'Iuran pasar, retribusi kebersihan, perpanjangan izin'],
            ['6-1111', 'Beban Selisih Persediaan', 'beban', 'operasional', 'D', true, false, 'Selisih antara catatan stok dan hasil hitung fisik'],
            ['6-1199', 'Beban Lain-lain', 'beban', 'operasional', 'D', true, false, null],

            // ------------------------------------- PENDAPATAN DAN BEBAN DI LUAR USAHA
            ['7', 'PENDAPATAN DAN BEBAN LAIN', 'pendapatan_lain', 'lain', 'K', false, false, 'Di luar kegiatan pokok usaha'],
            ['7-1101', 'Pendapatan Bunga', 'pendapatan_lain', 'lain', 'K', true, false, 'Bunga tabungan atau deposito'],
            ['7-1102', 'Pendapatan Lain-lain', 'pendapatan_lain', 'lain', 'K', true, false, null],
            ['7-2101', 'Beban Bunga', 'beban_lain', 'lain', 'D', true, false, 'Bunga pinjaman bank atau koperasi'],
            ['7-2102', 'Beban Lain-lain', 'beban_lain', 'lain', 'D', true, false, null],

            // ------------------------------------------------- PAJAK PENGHASILAN
            ['8', 'PAJAK PENGHASILAN', 'pajak', 'pajak', 'D', false, false, null],
            ['8-1101', 'Beban Pajak Penghasilan Final', 'pajak', 'pajak', 'D', true, false, 'PPh Final 0,5% dari omzet menurut PP 55/2022'],
        ];

        $idPerKode = [];

        foreach ($bagan as [$kode, $nama, $kelompok, $sub, $normal, $detail, $kontra, $awam]) {
            // Induk ditentukan dari kodenya: "1-1101" beranak pada "1-1", yang
            // beranak pada "1". Dicari dengan memangkas kode dari belakang,
            // sehingga urutan larik di atas tidak perlu diatur khusus.
            $induk = null;

            for ($p = strlen($kode) - 1; $p > 0; $p--) {
                $calon = substr($kode, 0, $p);
                if (isset($idPerKode[$calon])) {
                    $induk = $idPerKode[$calon];
                    break;
                }
            }

            $akun = Akun::create([
                'kode' => $kode,
                'nama' => $nama,
                'induk_id' => $induk,
                'level' => substr_count($kode, '-') + 1,
                'kelompok' => $kelompok,
                'sub_kelompok' => $sub,
                'saldo_normal' => $normal,
                'detail' => $detail,
                'kontra' => $kontra,
                'sistem' => true,
                'aktif' => true,
                'nama_awam' => $awam,
            ]);

            $idPerKode[$kode] = $akun->id;
        }
    }

    /** Menunjuk akun mana yang dipakai tiap modul secara bawaan. */
    private function tunjukAkunBawaan(): void
    {
        $peta = [
            'akun_kas' => '1-1101',
            'akun_piutang' => '1-1301',
            'akun_persediaan' => '1-1401',
            'akun_utang' => '2-1101',
            'akun_penjualan' => '4-1101',
            'akun_retur_penjualan' => '4-1102',
            'akun_diskon_penjualan' => '4-1103',
            'akun_hpp' => '5-1101',
            'akun_ppn_masukan' => '1-1601',
            'akun_ppn_keluaran' => '2-1302',
            'akun_utang_pajak' => '2-1301',
            'akun_pph_final' => '8-1101',
            'akun_modal' => '3-1101',
            'akun_prive' => '3-1201',
            'akun_saldo_laba' => '3-1301',
            'akun_ikhtisar' => '3-1401',
            'akun_selisih_stok' => '6-1111',
            'akun_beban_penyusutan' => '6-1105',
            'akun_ongkos_kirim' => '7-1102',
            'akun_ongkos_angkut' => '5-1201',
        ];

        $id = Akun::whereIn('kode', $peta)->pluck('id', 'kode');

        foreach ($peta as $kunci => $kode) {
            Pengaturan::create([
                'kunci' => $kunci,
                'nilai' => $id[$kode] ?? null,
                'kelompok' => 'akun',
                'keterangan' => Pengaturan::AKUN_BAWAAN[$kunci] ?? null,
            ]);
        }

        foreach ([
            'metode_hpp' => 'rata_rata',
            'format_nota' => 'a4',
            'tampilkan_terbilang' => '1',
        ] as $kunci => $nilai) {
            Pengaturan::create(['kunci' => $kunci, 'nilai' => $nilai, 'kelompok' => 'umum']);
        }

        Pengaturan::lupakan();
    }

    /** Membuka tahun buku berjalan beserta dua belas periodenya. */
    private function bukaTahunBuku(): void
    {
        $tahun = (int) now()->year;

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
    }

    /** Satu tempat uang bawaan, supaya transaksi pertama bisa langsung dicatat. */
    private function siapkanKas(): void
    {
        AkunKas::create([
            'nama' => 'Kas Tunai',
            'jenis' => 'kas',
            'akun_id' => Akun::where('kode', '1-1101')->value('id'),
            'utama' => true,
            'aktif' => true,
        ]);
    }
}
