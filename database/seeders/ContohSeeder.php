<?php

namespace Database\Seeders;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Kontak;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Models\TransaksiKas;
use App\Services\KasService;
use App\Services\PembayaranService;
use App\Services\PembelianService;
use App\Services\PenjualanService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Data contoh sebuah toko buah selama satu bulan.
 *
 * Semuanya dibuat lewat service, bukan lewat penulisan langsung ke tabel. Itu
 * disengaja: seeder ini sekaligus menjadi uji jalan yang paling jujur — kalau
 * ada aturan pembukuan yang dilanggar, seeder gagal di tempat yang sama dengan
 * tempat pemakai sungguhan akan gagal.
 */
class ContohSeeder extends Seeder
{
    public function run(): void
    {
        $awal = now()->startOfMonth();

        $kontak = $this->kontak();
        $barang = $this->barang();
        $kas = $this->kas();

        $this->modalAwal($kas['tunai'], $awal);
        $this->belanja($barang, $kontak['pemasok'], $kas, $awal);
        $this->jualan($barang, $kontak['pelanggan'], $kas, $awal);
        $this->bebanBulanan($kas, $awal);
        $this->tagih($kas['bank'], $awal);
    }

    private function kontak(): array
    {
        $pemasok = Kontak::create([
            'kode' => 'PMS-001',
            'nama' => 'CV Sumber Tani Makmur',
            'jenis' => 'pemasok',
            'telepon' => '021-7412345',
            'kota' => 'Tangerang Selatan',
            'tempo_hari' => 14,
        ]);

        Kontak::create([
            'kode' => 'PMS-002',
            'nama' => 'Pasar Induk Kramat Jati',
            'jenis' => 'pemasok',
            'kota' => 'Jakarta Timur',
        ]);

        $pelanggan = Kontak::create([
            'kode' => 'PLG-001',
            'nama' => 'Katering Bu Hasanah',
            'jenis' => 'pelanggan',
            'telepon' => '0812-8877-4321',
            'kota' => 'Jakarta Selatan',
            'batas_piutang' => 10_000_000,
            'tempo_hari' => 30,
        ]);

        Kontak::create([
            'kode' => 'PLG-002',
            'nama' => 'Pembeli Umum',
            'jenis' => 'pelanggan',
            'catatan' => 'Dipakai untuk penjualan tunai yang tidak dicatat namanya.',
        ]);

        return ['pemasok' => $pemasok, 'pelanggan' => $pelanggan];
    }

    private function barang(): array
    {
        $buah = KategoriBarang::create(['nama' => 'Buah Segar']);
        KategoriBarang::create(['nama' => 'Kemasan']);

        $daftar = [
            ['BH-001', 'Jeruk Medan', 'kg', 18_000, 5],
            ['BH-002', 'Apel Fuji', 'kg', 35_000, 5],
            ['BH-003', 'Pisang Cavendish', 'sisir', 22_000, 3],
        ];

        $hasil = [];

        foreach ($daftar as [$kode, $nama, $satuan, $jual, $minimum]) {
            $hasil[$kode] = Barang::create([
                'kode' => $kode,
                'nama' => $nama,
                'kategori_id' => $buah->id,
                'jenis' => Barang::BARANG,
                'satuan' => $satuan,
                'harga_jual' => $jual,
                'stok_minimum' => $minimum,
            ]);
        }

        $hasil['JS-001'] = Barang::create([
            'kode' => 'JS-001',
            'nama' => 'Jasa Pengiriman dalam Kota',
            'jenis' => Barang::JASA,
            'satuan' => 'kali',
            'harga_jual' => 25_000,
            'akun_penjualan_id' => Akun::where('kode', '4-1201')->value('id'),
        ]);

        return $hasil;
    }

    private function kas(): array
    {
        $tunai = AkunKas::where('nama', 'Kas Tunai')->firstOrFail();

        $bank = AkunKas::create([
            'nama' => 'BRI Simpedes',
            'jenis' => 'bank',
            'akun_id' => Akun::where('kode', '1-1201')->value('id'),
            'bank' => 'Bank Rakyat Indonesia',
            'no_rekening' => '0123-01-004567-50-1',
            'atas_nama' => 'Warung Buah Segar',
        ]);

        return ['tunai' => $tunai, 'bank' => $bank];
    }

    /** Setoran modal pemilik: uang pertama yang masuk ke usaha. */
    private function modalAwal(AkunKas $kas, Carbon $awal): void
    {
        $service = app(KasService::class);

        $trx = $service->buat([
            'tanggal' => $awal->toDateString(),
            'jenis' => TransaksiKas::MASUK,
            'akun_kas_id' => $kas->id,
            'akun_lawan_id' => Akun::where('kode', '3-1101')->value('id'),
            'jumlah' => 25_000_000,
            'keterangan' => 'Setoran modal awal pemilik',
        ]);

        $service->posting($trx);
    }

    private function belanja(array $barang, Kontak $pemasok, array $kas, Carbon $awal): void
    {
        $service = app(PembelianService::class);

        // Kulakan pertama, tunai.
        $tunai = $service->buat([
            'tanggal' => $awal->copy()->addDays(1)->toDateString(),
            'kontak_id' => $pemasok->id,
            'cara_bayar' => Pembelian::TUNAI,
            'akun_kas_id' => $kas['tunai']->id,
            'referensi' => 'NOTA-8821',
            'biaya_kirim' => 150_000,
            'keterangan' => 'Kulakan awal bulan',
        ], [
            ['barang_id' => $barang['BH-001']->id, 'qty' => 100, 'harga' => 12_000],
            ['barang_id' => $barang['BH-002']->id, 'qty' => 60, 'harga' => 26_000],
            ['barang_id' => $barang['BH-003']->id, 'qty' => 80, 'harga' => 15_000],
        ]);

        $service->posting($tunai);

        // Kulakan kedua, kredit, dengan harga yang berbeda supaya harga pokok
        // rata-rata benar-benar bergerak dan bisa diperiksa.
        $kredit = $service->buat([
            'tanggal' => $awal->copy()->addDays(12)->toDateString(),
            'kontak_id' => $pemasok->id,
            'cara_bayar' => Pembelian::KREDIT,
            'tempo_hari' => 14,
            'referensi' => 'NOTA-8934',
            'diskon' => 200_000,
            'keterangan' => 'Kulakan pertengahan bulan',
        ], [
            ['barang_id' => $barang['BH-001']->id, 'qty' => 120, 'harga' => 13_500],
            ['barang_id' => $barang['BH-002']->id, 'qty' => 40, 'harga' => 28_000],
        ]);

        $service->posting($kredit);
    }

    private function jualan(array $barang, Kontak $pelanggan, array $kas, Carbon $awal): void
    {
        $service = app(PenjualanService::class);

        // Penjualan eceran harian, tunai.
        foreach ([2, 4, 6, 9, 14, 18, 21] as $hari) {
            $faktur = $service->buat([
                'tanggal' => $awal->copy()->addDays($hari)->toDateString(),
                'cara_bayar' => Penjualan::TUNAI,
                'akun_kas_id' => $kas['tunai']->id,
                'keterangan' => 'Penjualan eceran',
            ], [
                ['barang_id' => $barang['BH-001']->id, 'qty' => 6 + ($hari % 4), 'harga' => 18_000],
                ['barang_id' => $barang['BH-003']->id, 'qty' => 3 + ($hari % 3), 'harga' => 22_000],
            ]);

            $service->posting($faktur);
        }

        // Penjualan borongan ke katering, kredit, berikut jasa pengiriman.
        $borongan = $service->buat([
            'tanggal' => $awal->copy()->addDays(16)->toDateString(),
            'kontak_id' => $pelanggan->id,
            'cara_bayar' => Penjualan::KREDIT,
            'tempo_hari' => 30,
            'diskon' => 150_000,
            'keterangan' => 'Pesanan mingguan katering',
        ], [
            ['barang_id' => $barang['BH-001']->id, 'qty' => 40, 'harga' => 17_000],
            ['barang_id' => $barang['BH-002']->id, 'qty' => 25, 'harga' => 33_000],
            ['barang_id' => $barang['JS-001']->id, 'qty' => 2, 'harga' => 25_000],
        ]);

        $service->posting($borongan);
    }

    private function bebanBulanan(array $kas, Carbon $awal): void
    {
        $service = app(KasService::class);

        $beban = [
            [3, '6-1102', 1_500_000, 'Sewa kios bulan berjalan'],
            [5, '6-1101', 2_400_000, 'Gaji dua orang penjaga toko'],
            [10, '6-1103', 385_000, 'Listrik dan air'],
            [11, '6-1104', 120_000, 'Kantong plastik dan nota'],
            [15, '6-1107', 250_000, 'Bensin dan ongkos antar'],
            [20, '6-1110', 75_000, 'Retribusi kebersihan pasar'],
        ];

        foreach ($beban as [$hari, $kode, $jumlah, $keterangan]) {
            $trx = $service->buat([
                'tanggal' => $awal->copy()->addDays($hari)->toDateString(),
                'jenis' => TransaksiKas::KELUAR,
                'akun_kas_id' => $kas['tunai']->id,
                'akun_lawan_id' => Akun::where('kode', $kode)->value('id'),
                'jumlah' => $jumlah,
                'keterangan' => $keterangan,
            ]);

            $service->posting($trx);
        }

        // Menyetorkan sebagian uang laci ke bank, supaya laporan arus kas punya
        // contoh transfer yang tidak boleh terhitung sebagai penerimaan.
        $transfer = $service->buat([
            'tanggal' => $awal->copy()->addDays(22)->toDateString(),
            'jenis' => TransaksiKas::TRANSFER,
            'akun_kas_id' => $kas['tunai']->id,
            'akun_kas_tujuan_id' => $kas['bank']->id,
            'jumlah' => 5_000_000,
            'keterangan' => 'Setor uang laci ke rekening BRI',
        ]);

        $service->posting($transfer);
    }

    /** Katering membayar sebagian tagihannya lewat transfer. */
    private function tagih(AkunKas $bank, Carbon $awal): void
    {
        $faktur = Penjualan::belumLunas()->orderBy('tanggal')->first();

        if (! $faktur) {
            return;
        }

        app(PembayaranService::class)->lunasiSatu($faktur, [
            'tanggal' => $awal->copy()->addDays(24)->toDateString(),
            'akun_kas_id' => $bank->id,
            'jumlah' => round($faktur->sisa() * 0.6, 2),
            'metode' => 'transfer',
            'referensi' => 'TRF/BRI/99120',
            'keterangan' => "Pembayaran sebagian {$faktur->nomor}",
        ]);
    }
}
