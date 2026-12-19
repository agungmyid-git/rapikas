<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\LogPusat;
use App\Models\Usaha;
use App\Tenancy\PengelolaUsaha;
use App\Tenancy\PenyediaUsaha;
use Tests\TestCase;

/**
 * Menutup dan membuka kembali pembukuan sebuah usaha.
 *
 * Yang paling penting dibuktikan di sini bukan bahwa tombolnya bekerja,
 * melainkan bahwa menutup **tidak** menghapus. Pembukuan yang ditutup harus
 * masih utuh saat dibuka lagi — kalau tidak, tombol yang dikira aman ternyata
 * memusnahkan pembukuan orang, dan itu baru ketahuan saat sudah terlambat.
 */
class TutupUsahaTest extends TestCase
{
    // ------------------------------------------------------------- menutup

    public function test_pemilik_menutup_pembukuannya(): void
    {
        $this->sebagai('pemilik')
            ->post(route('usaha.nonaktifkan'), ['nama_usaha' => $this->usaha->nama])
            ->assertRedirect(route('usaha.pilih'));

        $this->assertSame(Usaha::NONAKTIF, $this->usaha->fresh()->status);
        $this->assertTrue($this->usaha->fresh()->nonaktif());
    }

    public function test_nama_yang_salah_ketik_tidak_menutup_apa_pun(): void
    {
        $this->sebagai('pemilik')
            ->post(route('usaha.nonaktifkan'), ['nama_usaha' => 'Warung Yang Lain'])
            ->assertRedirect();

        $this->assertSame(Usaha::AKTIF, $this->usaha->fresh()->status,
            'Salah ketik namanya harus membatalkan, bukan menutup usaha yang keliru.');
    }

    /**
     * Admin mengurus segalanya di dalam usaha, tetapi tidak mencabut jalan
     * masuk seluruh orang sekaligus. Itu hak pemiliknya.
     */
    public function test_admin_tidak_boleh_menutup_pembukuan(): void
    {
        $this->sebagai('admin')
            ->post(route('usaha.nonaktifkan'), ['nama_usaha' => $this->usaha->nama])
            ->assertForbidden();

        $this->assertSame(Usaha::AKTIF, $this->usaha->fresh()->status);
    }

    public function test_penutupan_meninggalkan_jejak(): void
    {
        $this->sebagai('pemilik')
            ->post(route('usaha.nonaktifkan'), ['nama_usaha' => $this->usaha->nama]);

        $jejak = LogPusat::where('aksi', 'usaha_dinonaktifkan')->first();

        $this->assertNotNull($jejak, 'Menutup pembukuan orang harus meninggalkan catatan.');
        $this->assertSame($this->usaha->id, $jejak->usaha_id);
        $this->assertSame($this->pengguna->id, $jejak->user_id);
    }

    // ------------------------------------------------- tertutup, tapi utuh

    public function test_usaha_yang_ditutup_tidak_bisa_dibuka_lagi(): void
    {
        $this->usaha->update(['status' => Usaha::NONAKTIF]);

        $this->actingAs($this->pengguna)
            ->post(route('usaha.buka', $this->usaha))
            ->assertForbidden();
    }

    public function test_usaha_yang_ditutup_hilang_dari_daftar_pilihan(): void
    {
        $this->usaha->update(['status' => Usaha::NONAKTIF]);

        $this->assertFalse(
            $this->pengguna->usahaTersedia()->where('usaha.id', $this->usaha->id)->exists(),
            'Usaha yang ditutup tidak boleh muncul sebagai pilihan yang bisa dibuka.'
        );
    }

    /**
     * Inti seluruh berkas ini: menutup bukan menghapus.
     */
    public function test_pembukuannya_masih_utuh_sesudah_ditutup(): void
    {
        $this->bukaLagi();
        $sebelum = Akun::count();

        $this->assertGreaterThan(0, $sebelum, 'Prasyaratnya: bagan akunnya memang ada.');

        $this->sebagai('pemilik')
            ->post(route('usaha.nonaktifkan'), ['nama_usaha' => $this->usaha->nama]);

        // Basis datanya masih ada dan isinya tidak berkurang.
        $this->assertTrue(
            app(PenyediaUsaha::class)->basisDataAda($this->usaha->basis_data),
            'Menutup pembukuan tidak boleh menyentuh basis datanya.'
        );

        app(PengelolaUsaha::class)->pakai($this->usaha->fresh());

        $this->assertSame($sebelum, Akun::count());
    }

    // ------------------------------------------------------ membuka kembali

    public function test_pemilik_membuka_kembali_pembukuan_yang_ditutup(): void
    {
        $this->usaha->update(['status' => Usaha::NONAKTIF]);

        $this->actingAs($this->pengguna)
            ->post(route('usaha.aktifkan', $this->usaha))
            ->assertRedirect(route('usaha.pilih'));

        $this->assertSame(Usaha::AKTIF, $this->usaha->fresh()->status);
    }

    /**
     * Usaha nonaktif tidak muncul di usahaTersedia(), jadi tanpa daftar
     * tersendiri pemiliknya akan terkurung di luar pembukuannya sendiri —
     * persis keadaan yang hendak dihindari.
     */
    public function test_pemilik_melihat_pembukuan_yang_ditutup_di_halaman_pilihan(): void
    {
        $this->usaha->update(['status' => Usaha::NONAKTIF]);

        $this->actingAs($this->pengguna)
            ->get(route('usaha.pilih'))
            ->assertOk()
            ->assertSee($this->usaha->nama)
            ->assertSee('Buka kembali');
    }

    public function test_yang_bukan_pemilik_tidak_bisa_membuka_kembali(): void
    {
        $this->usaha->pengguna()->updateExistingPivot($this->pengguna->id, ['peran' => 'admin']);
        $this->usaha->update(['status' => Usaha::NONAKTIF]);

        $this->actingAs($this->pengguna)
            ->post(route('usaha.aktifkan', $this->usaha))
            ->assertForbidden();

        $this->assertSame(Usaha::NONAKTIF, $this->usaha->fresh()->status);
    }

    protected function tearDown(): void
    {
        // Berkas uji berikutnya menyangka usahanya aktif.
        $this->usaha->update(['status' => Usaha::AKTIF]);

        parent::tearDown();
    }
}
