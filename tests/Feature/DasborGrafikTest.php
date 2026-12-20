<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Support\Grafik;
use Tests\TestCase;

/**
 * Grafik di dasbor: penjualan dan beban 6 bulan, serta saldo uang 30 hari.
 * Angkanya diambil dari buku besar yang sama dengan laporan.
 */
class DasborGrafikTest extends TestCase
{
    private function kas(string $jenis, string $tanggal, string $akunLawan, int $jumlah): void
    {
        $this->bukaLagi();
        $kas = AkunKas::firstOrFail()->id;
        $lawan = Akun::where('kode', $akunLawan)->value('id');

        $this->sebagai('pemilik')->post(route('kas.simpan'), [
            'jenis' => $jenis,
            'tanggal' => $tanggal,
            'akun_kas_id' => $kas,
            'akun_lawan_id' => $lawan,
            'jumlah' => $jumlah,
            'keterangan' => 'Uji grafik dasbor',
            'metode' => 'tunai',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('galat');
    }

    public function test_dasbor_menampilkan_dua_grafik(): void
    {
        $this->sebagai('pemilik')->get('/dasbor?sampai=2026-12-20')
            ->assertOk()
            ->assertSee('Penjualan dan beban')
            ->assertSee('Saldo uang')
            ->assertSee('Lihat dalam tabel')
            ->assertViewHas('bulanan', fn ($b) => count($b) === 6 && $b[5]['label'] === 'Des' && $b[0]['label'] === 'Jul')
            ->assertViewHas('saldoHarian', fn ($s) => count($s) === 30
                && $s[0]['tanggal'] === '2026-11-21' && $s[29]['tanggal'] === '2026-12-20');
    }

    public function test_angka_grafik_mengikuti_transaksi(): void
    {
        $this->kas('masuk', '2026-11-10', '4-1201', 2_000_000);
        $this->kas('masuk', '2026-12-05', '4-1201', 3_000_000);
        $this->kas('keluar', '2026-12-10', '6-1102', 500_000);

        $this->bukaLagi();
        $respon = $this->sebagai('pemilik')->get('/dasbor?sampai=2026-12-20')->assertOk();

        $bulanan = $respon->viewData('bulanan');
        $this->assertEquals(3_000_000, $bulanan[5]['penjualan']);
        $this->assertEquals(500_000, $bulanan[5]['beban']);
        $this->assertEquals(2_500_000, $bulanan[5]['laba']);
        $this->assertEquals(2_000_000, $bulanan[4]['penjualan']);

        $saldo = array_column($respon->viewData('saldoHarian'), 'saldo', 'tanggal');
        $this->assertEquals(3_000_000, $saldo['2026-12-05'] - $saldo['2026-12-04']);
        $this->assertEquals(-500_000, $saldo['2026-12-10'] - $saldo['2026-12-09']);
        $this->assertEquals($saldo['2026-12-10'], $saldo['2026-12-20']);
    }

    public function test_pembantu_grafik(): void
    {
        $this->assertEquals(2.5, Grafik::langkahRapi(2.2));
        $this->assertEquals(5_000_000, Grafik::langkahRapi(4_100_000));
        $this->assertEquals(1, Grafik::langkahRapi(0.9));
        $this->assertSame('500 rb', Grafik::ringkas(500_000));
        $this->assertSame('1,5 jt', Grafik::ringkas(1_500_000));
        $this->assertSame('0', Grafik::ringkas(0));
        $this->assertStringStartsWith('−', Grafik::ringkas(-2_000_000));
    }
}
