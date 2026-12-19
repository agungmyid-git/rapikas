<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Barang;
use App\Models\PajakFinal;
use App\Models\Penjualan;
use App\Models\Periode;
use App\Models\TransaksiKas;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\KasService;
use App\Services\PajakService;
use App\Services\PenjualanService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * PPh Final UMKM menurut PP 55/2022.
 *
 * Dua hal yang paling mudah salah, dan keduanya diuji di sini:
 *
 *   1. Dasarnya peredaran bruto, bukan laba. Rugi pun tetap terutang pajak.
 *   2. Pembebasan Rp500 juta dihitung atas akumulasi setahun, bukan per bulan.
 *      Pada bulan ketika akumulasi melewati batas, sebagian omzet bulan itu
 *      dibebaskan dan sisanya dikenai pajak.
 */
class PajakTest extends TestCase
{
    private PajakService $pajak;

    private PenjualanService $penjualan;

    private Barang $jasa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pajak = app(PajakService::class);
        $this->penjualan = app(PenjualanService::class);

        $this->jasa = Barang::create([
            'kode' => 'JS-01',
            'nama' => 'Jasa',
            'jenis' => Barang::JASA,
            'satuan' => 'paket',
            'harga_jual' => 1_000_000,
            'akun_penjualan_id' => Akun::where('kode', '4-1201')->value('id'),
        ]);
    }

    public function test_pajak_dihitung_dari_omzet_bukan_dari_laba(): void
    {
        // Omzet 20 juta, beban 25 juta — usahanya rugi, tetapi pajaknya tetap ada.
        $this->jual(20_000_000);
        $this->keluarkan(25_000_000);

        // Usaha badan tidak berhak atas pembebasan, jadi seluruh omzet dikenai.
        $this->aturUsaha(['bentuk_badan' => 'cv']);

        $pajak = $this->pajak->hitung($this->periodeBulanIni());

        $this->assertSame('20000000.00', $pajak->omzet_bruto);
        $this->assertSame('100000.00', $pajak->jumlah, '0,5% dari Rp20 juta, meski usahanya rugi.');
    }

    public function test_orang_pribadi_dibebaskan_sampai_lima_ratus_juta(): void
    {
        $this->jual(100_000_000);

        $pajak = $this->pajak->hitung($this->periodeBulanIni());

        $this->assertSame('100000000.00', $pajak->omzet_dibebaskan);
        $this->assertSame('0.00', $pajak->dasar_pengenaan);
        $this->assertSame('0.00', $pajak->jumlah,
            'Selama akumulasi setahun masih di bawah Rp500 juta, tidak ada pajak terutang.');
    }

    /**
     * Bulan ketika akumulasi melewati Rp500 juta.
     *
     * Perhitungan yang memperlakukan tiap bulan sendiri-sendiri akan salah
     * persis pada bulan ini: sebagian omzetnya masih dibebaskan, sisanya kena.
     */
    public function test_pembebasan_terbagi_pada_bulan_saat_batas_terlampaui(): void
    {
        $tahun = (int) now()->year;

        // Januari–Februari: Rp450 juta, seluruhnya dibebaskan.
        $this->jual(450_000_000, Carbon::create($tahun, 1, 20)->toDateString());
        $this->pajak->hitung($this->periode(1));

        // Maret: Rp120 juta. Sisa pembebasan tinggal Rp50 juta.
        $this->jual(120_000_000, Carbon::create($tahun, 3, 10)->toDateString());

        $maret = $this->pajak->hitung($this->periode(3));

        $this->assertSame('120000000.00', $maret->omzet_bruto);
        $this->assertSame('50000000.00', $maret->omzet_dibebaskan, 'Sisa jatah pembebasan.');
        $this->assertSame('70000000.00', $maret->dasar_pengenaan);
        $this->assertSame('350000.00', $maret->jumlah, '0,5% dari Rp70 juta.');
    }

    public function test_bulan_sesudah_batas_terlampaui_dikenai_penuh(): void
    {
        $tahun = (int) now()->year;

        $this->jual(600_000_000, Carbon::create($tahun, 1, 20)->toDateString());
        $this->pajak->hitung($this->periode(1));

        $this->jual(80_000_000, Carbon::create($tahun, 2, 15)->toDateString());
        $februari = $this->pajak->hitung($this->periode(2));

        $this->assertSame('0.00', $februari->omzet_dibebaskan);
        $this->assertSame('400000.00', $februari->jumlah, '0,5% dari seluruh Rp80 juta.');
    }

    public function test_retur_dan_potongan_mengurangi_peredaran_bruto(): void
    {
        $this->aturUsaha(['bentuk_badan' => 'pt']);

        $this->penjualan->posting($this->penjualan->buat([
            'tanggal' => now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'diskon' => 2_000_000,
        ], [
            ['barang_id' => $this->jasa->id, 'qty' => 1, 'harga' => 10_000_000],
        ]));

        $pajak = $this->pajak->hitung($this->periodeBulanIni());

        $this->assertSame('8000000.00', $pajak->omzet_bruto,
            'Potongan penjualan mengurangi peredaran bruto; yang dipajaki adalah yang menjadi hak usaha.');
        $this->assertSame('40000.00', $pajak->jumlah);
    }

    public function test_jurnal_pajak_membentuk_beban_dan_utang(): void
    {
        $this->aturUsaha(['bentuk_badan' => 'cv']);
        $this->jual(20_000_000);

        $pajak = $this->pajak->jurnalkan($this->pajak->hitung($this->periodeBulanIni()));

        $bukuBesar = app(BukuBesarService::class);

        $this->assertSame(100_000.0, $bukuBesar->saldo(Akun::where('kode', '8-1101')->value('id')),
            'Beban PPh Final diakui pada bulan terjadinya, meski disetor bulan berikutnya.');
        $this->assertSame(100_000.0, $bukuBesar->saldo(Akun::where('kode', '2-1301')->value('id')),
            'Utang pajak timbul sebesar yang sama.');
        $this->assertNotNull($pajak->jurnal_id);
    }

    public function test_setoran_mengurangi_utang_pajak_dan_kas(): void
    {
        $this->aturUsaha(['bentuk_badan' => 'cv']);
        $this->jual(20_000_000);

        $pajak = $this->pajak->jurnalkan($this->pajak->hitung($this->periodeBulanIni()));

        $this->pajak->setor($pajak, now()->toDateString(), AkunKas::firstOrFail()->id, 'NTPN-UJI-001');

        $bukuBesar = app(BukuBesarService::class);

        $this->assertSame(0.0, $bukuBesar->saldo(Akun::where('kode', '2-1301')->value('id')),
            'Utang pajak lunas sesudah disetor.');
        $this->assertSame(PajakFinal::DISETOR, $pajak->fresh()->status);
        $this->assertSame('NTPN-UJI-001', $pajak->fresh()->ntpn);
    }

    public function test_pajak_yang_sudah_dijurnalkan_tidak_dihitung_ulang(): void
    {
        $this->aturUsaha(['bentuk_badan' => 'cv']);
        $this->jual(20_000_000);

        $this->pajak->jurnalkan($this->pajak->hitung($this->periodeBulanIni()));

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah dijurnalkan/i');

        $this->pajak->hitung($this->periodeBulanIni());
    }

    public function test_batas_setor_tanggal_lima_belas_bulan_berikutnya(): void
    {
        $this->aturUsaha(['bentuk_badan' => 'cv']);
        $this->jual(20_000_000);

        $pajak = $this->pajak->hitung($this->periodeBulanIni());
        $tempo = $pajak->jatuhTempoSetor();

        $this->assertSame(15, $tempo->day);
        $this->assertSame(now()->copy()->addMonthNoOverflow()->month, $tempo->month);
    }

    // ---------------------------------------------------------------- bantu

    private function jual(float $nilai, ?string $tanggal = null): void
    {
        $this->penjualan->posting($this->penjualan->buat([
            'tanggal' => $tanggal ?? now()->toDateString(),
            'cara_bayar' => Penjualan::TUNAI,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
        ], [
            ['barang_id' => $this->jasa->id, 'qty' => 1, 'harga' => $nilai],
        ]));
    }

    private function keluarkan(float $nilai): void
    {
        $kas = app(KasService::class);

        $kas->posting($kas->buat([
            'tanggal' => now()->toDateString(),
            'jenis' => TransaksiKas::KELUAR,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'akun_lawan_id' => Akun::where('kode', '6-1101')->value('id'),
            'jumlah' => $nilai,
            'keterangan' => 'Beban gaji',
        ]));
    }

    private function periodeBulanIni(): Periode
    {
        return Periode::untukTanggal(now()->toDateString());
    }

    private function periode(int $bulan): Periode
    {
        return Periode::where('bulan', $bulan)->firstOrFail();
    }
}
