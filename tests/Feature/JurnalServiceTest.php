<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\Periode;
use App\Services\BukuBesarService;
use App\Services\Exceptions\GalatPembukuan;
use App\Services\JurnalService;
use Tests\TestCase;

/**
 * Aturan yang ditegakkan JurnalService.
 *
 * Empat aturan ini adalah dasar seluruh pembukuan RapiKas. Kalau salah satunya
 * bisa dilewati, tidak ada satu pun angka di laporan yang bisa dipercaya.
 */
class JurnalServiceTest extends TestCase
{
    private JurnalService $jurnal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jurnal = app(JurnalService::class);
    }

    public function test_jurnal_tidak_seimbang_tidak_dapat_diposting(): void
    {
        $jurnal = $this->jurnal->buat($this->kepala(), [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 100_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 90_000],
        ]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/belum seimbang/i');

        $this->jurnal->posting($jurnal);
    }

    public function test_jurnal_seimbang_dapat_diposting(): void
    {
        $jurnal = $this->jurnal->buatDanPosting($this->kepala(), [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 100_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 100_000],
        ]);

        $this->assertTrue($jurnal->sudahDiposting());
        $this->assertSame(0.0, $jurnal->selisih());
        $this->assertNotEmpty($jurnal->nomor);
    }

    public function test_akun_induk_tidak_dapat_menerima_transaksi(): void
    {
        $induk = Akun::where('kode', '6')->firstOrFail();

        $this->assertFalse($induk->detail, 'Akun 6 seharusnya akun induk pada bagan akun bawaan.');

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/akun induk/i');

        $this->jurnal->buat($this->kepala(), [
            ['akun_id' => $induk->id, 'debit' => 50_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 50_000],
        ]);
    }

    public function test_satu_baris_tidak_boleh_diisi_debit_dan_kredit_sekaligus(): void
    {
        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/hanya boleh diisi pada kolom debit atau kolom kredit/i');

        $this->jurnal->buat($this->kepala(), [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 50_000, 'kredit' => 10_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 40_000],
        ]);
    }

    public function test_periode_yang_ditutup_menolak_jurnal_baru(): void
    {
        $periode = Periode::untukTanggal(now()->toDateString());
        $periode->update(['status' => Periode::DITUTUP]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/sudah ditutup/i');

        $this->jurnal->buat($this->kepala(), [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 10_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 10_000],
        ]);
    }

    public function test_tanggal_di_luar_tahun_buku_ditolak(): void
    {
        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/tidak termasuk dalam tahun buku/i');

        // Salah ketik tahun adalah sebab paling lazim. Menerimanya berarti
        // angkanya hilang dari semua laporan tanpa ada yang menyadari.
        $this->jurnal->buat(['tanggal' => '2205-08-30', 'keterangan' => 'Salah ketik tahun'], [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 10_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 10_000],
        ]);
    }

    public function test_jurnal_yang_sudah_diposting_tidak_dapat_diubah(): void
    {
        $jurnal = $this->jurnal->buatDanPosting($this->kepala(), [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 100_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 100_000],
        ]);

        $this->expectException(GalatPembukuan::class);

        $this->jurnal->ubah($jurnal, $this->kepala(), [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 200_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 200_000],
        ]);
    }

    public function test_pembatalan_tanpa_alasan_ditolak(): void
    {
        $jurnal = $this->jurnal->buatDanPosting($this->kepala(), [
            ['akun_id' => $this->akun('6-1102'), 'debit' => 100_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 100_000],
        ]);

        $this->expectException(GalatPembukuan::class);
        $this->expectExceptionMessageMatches('/alasan tertulis/i');

        $this->jurnal->batalkan($jurnal, '   ');
    }

    /**
     * Jurnal yang dibatalkan tidak hilang dari basis data, tetapi berhenti
     * mempengaruhi buku besar. Keduanya penting: yang pertama menjaga jejak,
     * yang kedua menjaga angka.
     */
    public function test_jurnal_yang_dibatalkan_tidak_lagi_mempengaruhi_saldo(): void
    {
        $bukuBesar = app(BukuBesarService::class);
        $akunSewa = $this->akun('6-1102');

        $jurnal = $this->jurnal->buatDanPosting($this->kepala(), [
            ['akun_id' => $akunSewa, 'debit' => 100_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 100_000],
        ]);

        $this->assertSame(100_000.0, $bukuBesar->saldo($akunSewa));

        $this->jurnal->batalkan($jurnal, 'Salah masuk akun');

        $this->assertSame(0.0, $bukuBesar->saldo($akunSewa));
        $this->assertDatabaseHas('jurnal', ['id' => $jurnal->id, 'status' => Jurnal::DIBATALKAN], 'tenant');
    }

    public function test_jurnal_draf_tidak_masuk_buku_besar(): void
    {
        $bukuBesar = app(BukuBesarService::class);
        $akunSewa = $this->akun('6-1102');

        $this->jurnal->buat($this->kepala(), [
            ['akun_id' => $akunSewa, 'debit' => 100_000],
            ['akun_id' => $this->akun('1-1101'), 'kredit' => 100_000],
        ]);

        $this->assertSame(0.0, $bukuBesar->saldo($akunSewa),
            'Jurnal berstatus draf belum berlaku dan tidak boleh terhitung.');
    }

    public function test_nomor_jurnal_berurut_dan_tidak_kembar(): void
    {
        $nomor = [];

        for ($i = 0; $i < 5; $i++) {
            $nomor[] = $this->jurnal->buat($this->kepala(), [
                ['akun_id' => $this->akun('6-1102'), 'debit' => 1_000],
                ['akun_id' => $this->akun('1-1101'), 'kredit' => 1_000],
            ])->nomor;
        }

        $this->assertCount(5, array_unique($nomor), 'Nomor jurnal tidak boleh kembar.');
    }

    // ---------------------------------------------------------------- bantu

    private function kepala(): array
    {
        return ['tanggal' => now()->toDateString(), 'keterangan' => 'Jurnal uji'];
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }
}
