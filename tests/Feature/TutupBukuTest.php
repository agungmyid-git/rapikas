<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Jurnal;
use App\Models\Penjualan;
use App\Models\Periode;
use App\Models\TahunBuku;
use App\Models\TransaksiKas;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\JurnalService;
use App\Services\KasService;
use App\Services\LaporanService;
use App\Services\PenjualanService;
use App\Services\TutupBukuService;
use Tests\TestCase;

/**
 * Tutup periode dan tutup tahun buku.
 *
 * Menutup periode mengunci; menutup tahun memindahkan angka. Yang paling
 * penting dibuktikan: sesudah tahun ditutup, saldo pendapatan dan beban kembali
 * nol dan labanya sudah berpindah ke Saldo Laba. Tanpa jurnal penutup, laba
 * tahun lalu ikut terhitung lagi di tahun berikutnya.
 */
class TutupBukuTest extends TestCase
{
    private TutupBukuService $tutupBuku;

    private BukuBesarService $bukuBesar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tutupBuku = app(TutupBukuService::class);
        $this->bukuBesar = app(BukuBesarService::class);
    }

    public function test_periode_yang_ditutup_mengunci_transaksi(): void
    {
        $periode = Periode::untukTanggal(now()->toDateString());

        $this->tutupSemuaSebelum($periode);
        $this->tutupBuku->tutupPeriode($periode);

        $this->assertFalse($periode->fresh()->terbuka());

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah ditutup/i');

        $this->jual(100_000);
    }

    public function test_periode_tidak_dapat_ditutup_bila_bulan_sebelumnya_masih_terbuka(): void
    {
        $maret = Periode::where('bulan', 3)->firstOrFail();

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/lebih dahulu/i');

        $this->tutupBuku->tutupPeriode($maret);
    }

    public function test_periode_tidak_dapat_ditutup_bila_masih_ada_draf(): void
    {
        $januari = Periode::where('bulan', 1)->firstOrFail();

        app(JurnalService::class)->buat([
            'tanggal' => $januari->tanggal_mulai->toDateString(),
            'keterangan' => 'Draf yang tertinggal',
        ], [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 50_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 50_000],
        ]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/berstatus draf/i');

        $this->tutupBuku->tutupPeriode($januari);
    }

    public function test_membuka_kembali_periode_harus_disertai_alasan(): void
    {
        $januari = Periode::where('bulan', 1)->firstOrFail();
        $this->tutupBuku->tutupPeriode($januari);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/alasan tertulis/i');

        $this->tutupBuku->bukaPeriode($januari->fresh(), '  ');
    }

    public function test_tutup_tahun_memindahkan_laba_ke_saldo_laba(): void
    {
        $this->jual(10_000_000);
        $this->keluarkan(4_000_000);

        $laba = app(LaporanService::class)->labaBerjalan(now()->toDateString());
        $this->assertSame(6_000_000.0, $laba);

        $tahun = TahunBuku::aktif();
        $this->tutupSemua($tahun);

        $this->tutupBuku->tutupTahun($tahun->fresh());

        $akhir = $tahun->tanggal_selesai->toDateString();

        $this->assertSame(0.0, $this->saldo('4-1201', $akhir), 'Pendapatan kembali nol.');
        $this->assertSame(0.0, $this->saldo('6-1101', $akhir), 'Beban kembali nol.');
        $this->assertSame(6_000_000.0, $this->saldo('3-1301', $akhir), 'Labanya pindah ke Saldo Laba.');
        $this->assertSame(0.0, $this->saldo('3-1401', $akhir), 'Ikhtisar Laba Rugi habis dipakai.');

        $this->assertSame(TahunBuku::DITUTUP, $tahun->fresh()->status);
    }

    public function test_neraca_tetap_seimbang_sesudah_tutup_tahun(): void
    {
        $this->jual(10_000_000);
        $this->keluarkan(4_000_000);

        $tahun = TahunBuku::aktif();
        $this->tutupSemua($tahun);
        $this->tutupBuku->tutupTahun($tahun->fresh());

        $posisi = app(LaporanService::class)->posisiKeuangan($tahun->tanggal_selesai->toDateString());

        $this->assertSame(0.0, $posisi['selisih']);
        $this->assertSame(0.0, $posisi['laba_berjalan'],
            'Sesudah ditutup, tidak ada lagi laba berjalan yang menggantung di luar akun.');
    }

    public function test_jurnal_penutup_hanya_satu_dan_seimbang(): void
    {
        $this->jual(10_000_000);
        $this->keluarkan(4_000_000);

        $tahun = TahunBuku::aktif();
        $this->tutupSemua($tahun);
        $this->tutupBuku->tutupTahun($tahun->fresh());

        $penutup = Jurnal::where('jenis', 'penutup')->get();

        $this->assertCount(1, $penutup, 'Seluruh penutupan dijadikan satu bukti jurnal.');
        $this->assertTrue($penutup->first()->seimbang());
    }

    public function test_tahun_tidak_dapat_ditutup_bila_masih_ada_periode_terbuka(): void
    {
        $this->jual(1_000_000);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/belum ditutup/i');

        $this->tutupBuku->tutupTahun(TahunBuku::aktif());
    }

    public function test_membuka_tahun_baru_membuat_dua_belas_periode(): void
    {
        $tahunBaru = (int) now()->year + 1;

        $tb = $this->tutupBuku->bukaTahun($tahunBaru);

        $this->assertSame(12, $tb->periode()->count());
        $this->assertTrue($tb->aktif);
        $this->assertSame(1, TahunBuku::where('aktif', true)->count(),
            'Hanya boleh ada satu tahun buku yang aktif.');
    }

    // ---------------------------------------------------------------- bantu

    private function jual(float $nilai): void
    {
        $jasa = Barang::firstOrCreate(
            ['kode' => 'JS-01'],
            [
                'nama' => 'Jasa',
                'jenis' => Barang::JASA,
                'satuan' => 'paket',
                'harga_jual' => $nilai,
                'akun_penjualan_id' => $this->akun('4-1201'),
            ],
        );

        $penjualan = app(PenjualanService::class);

        $penjualan->posting($penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [
            ['barang_id' => $jasa->id, 'qty' => 1, 'harga' => $nilai],
        ]));
    }

    private function keluarkan(float $nilai): void
    {
        $kas = app(KasService::class);

        $kas->posting($kas->buat([
            'tanggal' => now()->toDateString(),
            'jenis' => TransaksiKas::KELUAR,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'akun_lawan_id' => $this->akun('6-1101'),
            'jumlah' => $nilai,
            'keterangan' => 'Beban gaji',
        ]));
    }

    private function tutupSemua(TahunBuku $tahun): void
    {
        foreach ($tahun->periode()->orderBy('bulan')->get() as $p) {
            $this->tutupBuku->tutupPeriode($p);
        }
    }

    private function tutupSemuaSebelum(Periode $sampai): void
    {
        $daftar = Periode::whereDate('tanggal_selesai', '<', $sampai->tanggal_mulai)
            ->orderBy('tanggal_mulai')->get();

        foreach ($daftar as $p) {
            $this->tutupBuku->tutupPeriode($p);
        }
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }

    private function saldo(string $kode, ?string $sampai = null): float
    {
        $tahun = TahunBuku::untukTanggal($sampai ?? now()->toDateString());

        return $this->bukuBesar->saldo(
            $this->akun($kode),
            $sampai,
            $tahun?->tanggal_mulai?->toDateString(),
        );
    }
}
