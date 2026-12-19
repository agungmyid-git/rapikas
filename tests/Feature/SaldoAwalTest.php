<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\Jurnal;
use App\Models\TransaksiKas;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\KasService;
use App\Services\LaporanService;
use App\Services\SaldoAwalService;
use Tests\TestCase;

/**
 * Saldo awal: memindahkan usaha yang sudah berjalan ke dalam RapiKas.
 *
 * Yang paling penting diuji adalah kecocokan antara nilai persediaan di neraca
 * dan nilai di kartu stok. Kalau keduanya berbeda sejak hari pertama, seluruh
 * harga pokok penjualan sesudahnya ikut salah dan tidak ada yang menyadarinya
 * sampai laporan tahunan diperiksa.
 */
class SaldoAwalTest extends TestCase
{
    private SaldoAwalService $saldoAwal;

    private BukuBesarService $bukuBesar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saldoAwal = app(SaldoAwalService::class);
        $this->bukuBesar = app(BukuBesarService::class);
    }

    public function test_saldo_awal_membentuk_neraca_yang_seimbang(): void
    {
        $barang = $this->barang();

        $jurnal = $this->saldoAwal->simpan(
            saldoAkun: [
                $this->akun('1-1101') => 2_000_000,   // uang di laci
                $this->akun('1-1301') => 1_500_000,   // piutang pelanggan
                $this->akun('2-1101') => 900_000,     // utang ke pemasok
            ],
            stok: [$barang->id => ['qty' => 50, 'nilai' => 600_000]],
        );

        $this->assertSame('saldo_awal', $jurnal->jenis);
        $this->assertTrue($jurnal->seimbang());

        $posisi = app(LaporanService::class)->posisiKeuangan(now()->toDateString());

        $this->assertSame(0.0, $posisi['selisih'], 'Neraca harus seimbang sejak saldo awal.');
        $this->assertSame(4_100_000.0, $posisi['total_aset'], 'Kas + piutang + persediaan.');
        $this->assertSame(900_000.0, $posisi['total_kewajiban']);
        $this->assertSame(3_200_000.0, $posisi['total_ekuitas'], 'Sisanya menjadi modal pemilik.');
    }

    public function test_nilai_persediaan_di_neraca_sama_dengan_kartu_stok(): void
    {
        $barang = $this->barang();

        $this->saldoAwal->simpan(
            saldoAkun: [$this->akun('1-1101') => 1_000_000],
            stok: [$barang->id => ['qty' => 40, 'nilai' => 480_000]],
        );

        $barang->refresh();

        $this->assertSame('40.0000', $barang->stok);
        $this->assertSame('480000.00', $barang->nilai_persediaan);
        $this->assertSame('12000.0000', $barang->hpp_rata2, 'Rp480.000 dibagi 40 kg.');

        $this->assertSame(
            480_000.0,
            $this->bukuBesar->saldo($this->akun('1-1401')),
            'Akun Persediaan di buku besar harus sama persis dengan kartu stok.'
        );
    }

    public function test_stok_awal_tanpa_nilai_ditolak(): void
    {
        $barang = $this->barang();

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/harus disertai nilai perolehannya/i');

        $this->saldoAwal->simpan(
            saldoAkun: [$this->akun('1-1101') => 1_000_000],
            stok: [$barang->id => ['qty' => 40, 'nilai' => 0]],
        );
    }

    public function test_akun_laba_rugi_tidak_boleh_punya_saldo_awal(): void
    {
        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/bukan akun neraca/i');

        $this->saldoAwal->simpan(
            saldoAkun: [
                $this->akun('1-1101') => 1_000_000,
                $this->akun('4-1101') => 5_000_000,   // Penjualan — tidak boleh
            ],
            stok: [],
        );
    }

    public function test_menyimpan_ulang_mengganti_bukan_menggandakan(): void
    {
        $barang = $this->barang();

        $this->saldoAwal->simpan(
            saldoAkun: [$this->akun('1-1101') => 1_000_000],
            stok: [$barang->id => ['qty' => 40, 'nilai' => 480_000]],
        );

        $this->saldoAwal->simpan(
            saldoAkun: [$this->akun('1-1101') => 2_500_000],
            stok: [$barang->id => ['qty' => 10, 'nilai' => 120_000]],
        );

        $this->assertSame(2_500_000.0, $this->bukuBesar->saldo($this->akun('1-1101')),
            'Saldo kas harus menjadi angka yang baru, bukan jumlah keduanya.');
        $this->assertSame(120_000.0, $this->bukuBesar->saldo($this->akun('1-1401')));
        $this->assertSame('10.0000', $barang->fresh()->stok);

        $this->assertSame(1, Jurnal::where('jenis', 'saldo_awal')->count(),
            'Hanya boleh ada satu jurnal saldo awal yang berlaku.');
    }

    public function test_saldo_awal_terkunci_sesudah_ada_transaksi(): void
    {
        $this->saldoAwal->simpan(
            saldoAkun: [$this->akun('1-1101') => 1_000_000],
            stok: [],
        );

        $this->assertTrue($this->saldoAwal->masihBolehDiisi(),
            'Jurnal saldo awal sendiri tidak boleh menghitung sebagai transaksi.');

        app(KasService::class)->posting(
            app(KasService::class)->buat([
                'tanggal' => now()->toDateString(),
                'jenis' => TransaksiKas::KELUAR,
                'akun_kas_id' => AkunKas::firstOrFail()->id,
                'akun_lawan_id' => $this->akun('6-1102'),
                'jumlah' => 100_000,
                'keterangan' => 'Bayar sewa',
            ])
        );

        $this->assertFalse($this->saldoAwal->masihBolehDiisi());

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah memuat transaksi/i');

        $this->saldoAwal->simpan(saldoAkun: [$this->akun('1-1101') => 9_000_000], stok: []);
    }

    /** Rekening bank yang sedang minus adalah keadaan yang sah dan harus bisa dicatat. */
    public function test_saldo_negatif_dibalik_sisinya(): void
    {
        $this->saldoAwal->simpan(
            saldoAkun: [
                $this->akun('1-1101') => 3_000_000,
                $this->akun('1-1201') => -250_000,
            ],
            stok: [],
        );

        $this->assertSame(-250_000.0, $this->bukuBesar->saldo($this->akun('1-1201')));

        $posisi = app(LaporanService::class)->posisiKeuangan(now()->toDateString());
        $this->assertSame(0.0, $posisi['selisih']);
    }

    // ---------------------------------------------------------------- bantu

    private function barang(): Barang
    {
        return Barang::create([
            'kode' => 'BRG-01',
            'nama' => 'Jeruk Medan',
            'jenis' => Barang::BARANG,
            'satuan' => 'kg',
            'harga_jual' => 18_000,
        ]);
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }
}
