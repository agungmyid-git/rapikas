<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Kontak;
use App\Models\LogAktivitas;
use ZipArchive;
use Tests\TestCase;

/**
 * Pemilik usaha bisa mengambil seluruh datanya kapan saja, dalam bentuk yang
 * bisa dibuka tanpa RapiKas. Selain pemilik tidak boleh.
 */
class UnduhDataTest extends TestCase
{
    public function test_pemilik_mengunduh_zip_berisi_csv_yang_sudah_didekripsi(): void
    {
        AkunKas::create([
            'nama' => 'BRI Simpedes', 'jenis' => 'bank',
            'akun_id' => $this->akun('1-1201'), 'no_rekening' => '0123-01-004567-50-1',
        ]);
        Kontak::create(['nama' => '=HYPERLINK("x")', 'jenis' => 'pelanggan', 'npwp' => '01.234.567.8-901.000']);

        $foto = \Illuminate\Http\UploadedFile::fake()->image('nota.jpg', 50, 50);
        $fotoAsli = $foto->getContent();
        $trx = app(\App\Services\KasService::class)->buat([
            'tanggal' => now()->toDateString(),
            'jenis' => \App\Models\TransaksiKas::KELUAR,
            'akun_kas_id' => AkunKas::firstOrFail()->id,
            'akun_lawan_id' => $this->akun('6-1102'),
            'jumlah' => 250_000,
            'keterangan' => 'Bayar sewa',
        ]);
        app(\App\Services\LampiranService::class)->unggah($trx, $foto);

        $jawaban = $this->sebagai('pemilik')->post(route('unduh-data.unduh'));

        $jawaban->assertOk();
        $this->assertStringContainsString('.zip', $jawaban->headers->get('content-disposition'));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($jawaban->getFile()->getPathname()));

        $isi = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $isi[basename($zip->getNameIndex($i))] = $zip->getFromIndex($i);
        }

        $this->assertArrayHasKey('BACA-SAYA.txt', $isi);
        $this->assertArrayHasKey('profil-usaha.csv', $isi);
        $this->assertArrayHasKey('jurnal.csv', $isi);
        $this->assertStringContainsString('0123-01-004567-50-1', $isi['akun_kas.csv']);
        $this->assertStringContainsString('01.234.567.8-901.000', $isi['kontak.csv']);
        // Rumus Excel dinetralkan.
        $this->assertStringContainsString("'=HYPERLINK", $isi['kontak.csv']);

        $berkasFoto = collect($isi)->filter(fn ($v, $k) => str_ends_with($k, '.jpg'))->first();
        $this->assertSame($fotoAsli, $berkasFoto, 'Lampiran di ZIP harus sudah didekripsi.');

        $this->bukaLagi();
        $this->assertTrue(LogAktivitas::where('aksi', 'unduh-data')->exists());
    }

    public function test_selain_pemilik_ditolak(): void
    {
        foreach (['admin', 'akuntan', 'kasir', 'pelihat'] as $peran) {
            $this->sebagai($peran)->post(route('unduh-data.unduh'))->assertForbidden();
            $this->sebagai($peran)->get(route('unduh-data.tampil'))->assertForbidden();
        }
    }

    public function test_halaman_unduh_tampil_untuk_pemilik(): void
    {
        $this->sebagai('pemilik')->get(route('unduh-data.tampil'))
            ->assertOk()
            ->assertSee('tidak terenkripsi');
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }
}
