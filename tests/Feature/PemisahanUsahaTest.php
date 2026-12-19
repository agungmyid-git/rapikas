<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Kontak;
use App\Models\Usaha;
use App\Tenancy\Exceptions\UsahaTidakDipilih;
use App\Tenancy\PengelolaUsaha;
use App\Tenancy\PenyediaUsaha;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pemisahan data antar UMKM.
 *
 * Inilah janji pokok RapiKas: pembukuan satu usaha tidak pernah terlihat oleh
 * usaha lain. Karena pemisahannya berupa basis data terpisah — bukan kolom
 * penyaring — yang perlu dibuktikan adalah bahwa koneksinya benar-benar
 * berpindah, dan bahwa kueri pembukuan menolak berjalan tanpa usaha terbuka.
 */
class PemisahanUsahaTest extends TestCase
{
    public function test_kueri_pembukuan_ditolak_tanpa_usaha_terbuka(): void
    {
        app(PengelolaUsaha::class)->lepas();

        $this->expectException(UsahaTidakDipilih::class);

        Akun::count();
    }

    public function test_data_dua_usaha_tidak_bercampur(): void
    {
        Kontak::create(['nama' => 'Pelanggan Usaha Pertama', 'jenis' => 'pelanggan']);

        $kedua = $this->usahaKedua();

        app(PengelolaUsaha::class)->sementara($kedua, function () {
            $this->assertSame(0, Kontak::count(), 'Usaha kedua seharusnya belum punya kontak sama sekali.');

            Kontak::create(['nama' => 'Pelanggan Usaha Kedua', 'jenis' => 'pelanggan']);

            $this->assertSame(1, Kontak::count());
        });

        // Kembali ke usaha pertama: kontak usaha kedua tidak boleh ikut terbaca.
        $this->assertSame(1, Kontak::count());
        $this->assertSame('Pelanggan Usaha Pertama', Kontak::first()->nama);

        $this->bongkar($kedua);
    }

    public function test_koneksi_dipulihkan_setelah_bekerja_di_usaha_lain(): void
    {
        $awal = DB::connection('tenant')->getDatabaseName();

        $kedua = $this->usahaKedua();

        app(PengelolaUsaha::class)->sementara($kedua, fn () => Kontak::count());

        $this->assertSame($awal, DB::connection('tenant')->getDatabaseName(),
            'Sesudah bekerja di usaha lain, koneksi harus kembali ke usaha semula.');

        $this->bongkar($kedua);
    }

    public function test_kegagalan_di_usaha_lain_tetap_memulihkan_koneksi(): void
    {
        $awal = DB::connection('tenant')->getDatabaseName();
        $kedua = $this->usahaKedua();

        try {
            app(PengelolaUsaha::class)->sementara($kedua, function () {
                throw new \RuntimeException('kegagalan buatan');
            });
        } catch (\RuntimeException) {
            // Memang disengaja.
        }

        $this->assertSame($awal, DB::connection('tenant')->getDatabaseName(),
            'Kegagalan pada satu usaha tidak boleh menyeret usaha berikutnya menulis ke basis data yang keliru.');

        $this->bongkar($kedua);
    }

    // ---------------------------------------------------------------- bantu

    private function usahaKedua(): Usaha
    {
        $penyedia = app(PenyediaUsaha::class);

        $usaha = Usaha::create([
            'nama' => 'Toko Uji Kedua',
            'slug' => 'toko-uji-kedua',
            'nama_pemilik' => 'Pemilik Uji',
            'jenis_usaha' => 'dagang',
            'bentuk_badan' => 'orang_pribadi',
            'basis_data' => $penyedia->namaBasisData('toko-uji-kedua'),
            'status' => Usaha::AKTIF,
        ]);

        $penyedia->sediakan($usaha);

        return $usaha->fresh();
    }

    private function bongkar(Usaha $usaha): void
    {
        $aktif = app(PengelolaUsaha::class)->aktif();

        app(PenyediaUsaha::class)->hapusBasisData($usaha);
        $usaha->delete();

        if ($aktif) {
            app(PengelolaUsaha::class)->pakai($aktif);
        }
    }
}
