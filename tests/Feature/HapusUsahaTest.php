<?php

namespace Tests\Feature;

use App\Models\LogPusat;
use App\Models\Usaha;
use App\Tenancy\PengelolaUsaha;
use App\Tenancy\PenyediaUsaha;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Penghapusan usaha lewat rapikas:hapus-usaha.
 *
 * Perintah ini membuang basis data utuh dan tidak dapat dibatalkan, sehingga
 * yang justru paling perlu dibuktikan adalah kapan ia **menolak** bekerja:
 * nama yang salah ketik, penegasan yang tidak ada, dan cadangan yang gagal.
 * Tes yang hanya membuktikan penghapusannya berhasil membiarkan tiga penjaga
 * itu diam-diam lepas tanpa ada yang tahu.
 */
class HapusUsahaTest extends TestCase
{
    private Usaha $sasaran;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sasaran = $this->usahaSasaran();
    }

    protected function tearDown(): void
    {
        // Kalau tesnya berhenti sebelum menghapus, sisanya dibereskan di sini
        // supaya berkas uji berikutnya tidak menemukan basis data menumpuk.
        $sisa = Usaha::where('slug', 'toko-hendak-dihapus')->first();

        if ($sisa) {
            File::deleteDirectory(app(PengelolaUsaha::class)->akarLampiran($sisa));
            app(PenyediaUsaha::class)->hapusBasisData($sisa);
            $sisa->delete();
        }

        app(PengelolaUsaha::class)->pakai($this->usaha);

        parent::tearDown();
    }

    // ------------------------------------------------------------- menolak

    public function test_slug_yang_tidak_dikenal_ditolak(): void
    {
        $this->artisan('rapikas:hapus-usaha', ['slug' => 'entah-apa'])
            ->expectsOutputToContain('Tidak ada usaha dengan slug')
            ->assertFailed();
    }

    public function test_nama_yang_salah_ketik_tidak_menghapus_apa_pun(): void
    {
        $this->artisan('rapikas:hapus-usaha', [
            'slug' => $this->sasaran->slug,
            '--konfirmasi' => 'Toko Yang Lain',
        ])->assertFailed();

        $this->assertTrue($this->masihAda(), 'Salah ketik namanya harus membatalkan seluruhnya.');
    }

    /**
     * Tanpa terminal, pertanyaan tidak pernah bisa dijawab. Perintah yang
     * menggantung tanpa pesan di dalam cron adalah kegagalan yang tidak
     * kelihatan sampai cadangannya ternyata tidak pernah jalan.
     */
    public function test_tanpa_penegasan_perintahnya_berhenti_dengan_petunjuk(): void
    {
        $this->artisan('rapikas:hapus-usaha', [
            'slug' => $this->sasaran->slug,
            '--no-interaction' => true,
        ])->expectsOutputToContain('--konfirmasi')->assertFailed();

        $this->assertTrue($this->masihAda());
    }

    /**
     * Penjaga yang paling menentukan. Permintaan "hapus data saya" tidak
     * jarang disusul "tolong kembalikan" dari orang yang sama.
     */
    public function test_cadangan_yang_gagal_membatalkan_penghapusan(): void
    {
        $this->artisan('rapikas:hapus-usaha', [
            'slug' => $this->sasaran->slug,
            '--konfirmasi' => $this->sasaran->nama,
            '--mysqldump' => 'mysqldump-yang-tidak-pernah-ada',
            '--tujuan' => storage_path('app/cadangan-uji'),
        ])->assertFailed();

        $this->assertTrue($this->masihAda(),
            'Basis datanya harus tetap ada selama cadangannya belum jadi.');

        File::deleteDirectory(storage_path('app/cadangan-uji'));
    }

    // ----------------------------------------------------------- menghapus

    public function test_penghapusan_membuang_basis_data_lampiran_dan_pendaftarannya(): void
    {
        $id = $this->sasaran->id;
        $basisData = $this->sasaran->basis_data;
        $lampiran = app(PengelolaUsaha::class)->akarLampiran($this->sasaran);

        File::ensureDirectoryExists($lampiran.'/2026/TransaksiKas');
        File::put($lampiran.'/2026/TransaksiKas/nota.jpg', 'sekadar isi');

        $this->artisan('rapikas:hapus-usaha', [
            'slug' => 'toko-hendak-dihapus',
            '--konfirmasi' => $this->sasaran->nama,
            '--tanpa-cadangan' => true,
        ])->assertSuccessful();

        $this->assertFalse(app(PenyediaUsaha::class)->basisDataAda($basisData));
        $this->assertDirectoryDoesNotExist($lampiran);
        $this->assertNull(Usaha::find($id));

        // Keanggotaannya ikut terbawa lewat cascade — akun yang tertinggal
        // menunjuk usaha yang tidak ada lagi akan mematahkan halaman pilihan.
        $this->assertSame(0, $this->pengguna->usaha()->where('usaha.id', $id)->count());
    }

    public function test_penghapusan_meninggalkan_jejak_yang_menyebut_namanya(): void
    {
        $nama = $this->sasaran->nama;

        $this->artisan('rapikas:hapus-usaha', [
            'slug' => 'toko-hendak-dihapus',
            '--konfirmasi' => $nama,
            '--tanpa-cadangan' => true,
        ])->assertSuccessful();

        $jejak = LogPusat::where('aksi', 'usaha_dihapus')->first();

        $this->assertNotNull($jejak);
        $this->assertStringContainsString($nama, $jejak->keterangan,
            'Kolom usaha_id ikut kosong saat barisnya hilang, jadi namanya harus ada di keterangan.');
        $this->assertSame('toko-hendak-dihapus', $jejak->data['slug']);
    }

    // ---------------------------------------------------------------- bantu

    private function masihAda(): bool
    {
        return Usaha::where('slug', 'toko-hendak-dihapus')->exists()
            && app(PenyediaUsaha::class)->basisDataAda($this->sasaran->basis_data);
    }

    private function usahaSasaran(): Usaha
    {
        $penyedia = app(PenyediaUsaha::class);

        $usaha = Usaha::create([
            'nama' => 'Toko Hendak Dihapus',
            'slug' => 'toko-hendak-dihapus',
            'nama_pemilik' => 'Pemilik Uji',
            'jenis_usaha' => 'dagang',
            'bentuk_badan' => 'orang_pribadi',
            'basis_data' => $penyedia->namaBasisData('toko-hendak-dihapus'),
            'status' => Usaha::AKTIF,
        ]);

        $penyedia->sediakan($usaha);

        $usaha->pengguna()->attach($this->pengguna->id, ['peran' => 'pemilik', 'aktif' => true]);

        // sediakan() membuka usaha yang disiapkannya; usaha uji yang semula
        // terbuka harus dikembalikan sebelum tesnya berjalan.
        app(PengelolaUsaha::class)->pakai($this->usaha);

        return $usaha->fresh();
    }
}
