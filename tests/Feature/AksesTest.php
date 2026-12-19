<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\TransaksiKas;
use App\Models\Usaha;
use App\Models\User;
use Tests\TestCase;

/**
 * Siapa boleh melakukan apa.
 *
 * Peran melekat pada pasangan orang–usaha, bukan pada orangnya. Yang diuji di
 * sini adalah bahwa batasnya benar-benar ditegakkan di tingkat permintaan, bukan
 * sekadar disembunyikan tombolnya di layar.
 */
class AksesTest extends TestCase
{
    public function test_halaman_pembukuan_menolak_tamu(): void
    {
        $this->get('/dasbor')->assertRedirect(route('login'));
    }

    public function test_pengguna_tanpa_usaha_terpilih_diarahkan_memilih(): void
    {
        $this->actingAs($this->pengguna);

        $this->get('/dasbor')->assertRedirect(route('usaha.pilih'));
    }

    public function test_pelihat_boleh_membaca_laporan(): void
    {
        $this->sebagai('pelihat')
            ->get('/laporan/posisi-keuangan')
            ->assertOk();
    }

    public function test_pelihat_tidak_boleh_menyimpan_transaksi(): void
    {
        $this->sebagai('pelihat')
            ->post('/kas', [
                'jenis' => 'keluar',
                'tanggal' => now()->toDateString(),
                'akun_kas_id' => AkunKas::firstOrFail()->id,
                'akun_lawan_id' => Akun::where('kode', '6-1102')->value('id'),
                'jumlah' => 100_000,
                'keterangan' => 'Coba dari peran pelihat',
            ])
            ->assertForbidden();

        $this->bukaLagi();
        $this->assertDatabaseCount('transaksi_kas', 0, 'tenant');
    }

    public function test_kasir_boleh_mencatat_kas_tetapi_tidak_boleh_membatalkan(): void
    {
        $kasId = AkunKas::firstOrFail()->id;
        $akunSewa = Akun::where('kode', '6-1102')->value('id');

        $this->sebagai('kasir')
            ->post('/kas', [
                'jenis' => 'keluar',
                'tanggal' => now()->toDateString(),
                'akun_kas_id' => $kasId,
                'akun_lawan_id' => $akunSewa,
                'jumlah' => 100_000,
                'keterangan' => 'Bayar sewa',
            ])
            ->assertRedirect();

        $this->bukaLagi();
        $trx = TransaksiKas::firstOrFail();

        $this->sebagai('kasir')
            ->post("/kas/{$trx->id}/batal", ['alasan' => 'Coba batalkan'])
            ->assertForbidden();
    }

    public function test_kasir_tidak_boleh_membuka_pengaturan_usaha(): void
    {
        $this->sebagai('kasir')->get('/pengaturan/usaha')->assertForbidden();
    }

    public function test_pemilik_lolos_tanpa_perlu_disebut_di_rute(): void
    {
        // Rute pengaturan dibatasi pada peran "admin"; pemilik tetap boleh masuk.
        $this->sebagai('pemilik')->get('/pengaturan/usaha')->assertOk();
    }

    public function test_usaha_yang_ditangguhkan_masih_bisa_dibaca_tetapi_tidak_ditulisi(): void
    {
        $kasId = AkunKas::firstOrFail()->id;
        $akunSewa = Akun::where('kode', '6-1102')->value('id');

        $this->aturUsaha(['status' => Usaha::DITANGGUHKAN]);

        $this->sebagai('pemilik')->get('/laporan/posisi-keuangan')->assertOk();

        $this->sebagai('pemilik')
            ->post('/kas', [
                'jenis' => 'keluar',
                'tanggal' => now()->toDateString(),
                'akun_kas_id' => $kasId,
                'akun_lawan_id' => $akunSewa,
                'jumlah' => 100_000,
                'keterangan' => 'Coba menulis saat ditangguhkan',
            ])
            ->assertForbidden();
    }

    public function test_pengguna_tidak_dapat_membuka_usaha_yang_bukan_haknya(): void
    {
        $orangLain = User::create([
            'nama' => 'Orang Lain',
            'email' => 'lain@rapikas.test',
            'password' => 'rahasia-uji',
        ])->sahkan();

        $this->actingAs($orangLain)
            ->post(route('usaha.buka', $this->usaha))
            ->assertForbidden();
    }

    public function test_akses_yang_dicabut_langsung_berlaku(): void
    {
        $this->sebagai('pemilik')->get('/dasbor')->assertOk();

        // Sesi masih memegang usaha_id, tetapi keanggotaannya sudah tidak ada.
        $this->usaha->pengguna()->updateExistingPivot($this->pengguna->id, ['aktif' => false]);

        $this->get('/dasbor')->assertRedirect(route('usaha.pilih'));
    }
}
