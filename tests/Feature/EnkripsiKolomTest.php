<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\AkunKas;
use App\Models\Kontak;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Nomor rekening dan NPWP tidak boleh tersimpan polos di basis data — isi
 * basis data yang bocor (cadangan, salinan, akses server) tidak boleh
 * memperlihatkannya. Lewat model, nilainya tetap terbaca seperti biasa.
 */
class EnkripsiKolomTest extends TestCase
{
    public function test_nomor_rekening_tersimpan_terenkripsi(): void
    {
        $kas = AkunKas::create([
            'nama' => 'BRI Simpedes',
            'jenis' => 'bank',
            'akun_id' => $this->akun('1-1201'),
            'no_rekening' => '0123-01-004567-50-1',
        ]);

        $mentah = DB::connection($kas->getConnectionName())
            ->table('akun_kas')->where('id', $kas->id)->value('no_rekening');

        $this->assertStringNotContainsString('004567', $mentah);
        $this->assertSame('0123-01-004567-50-1', $kas->fresh()->no_rekening);
    }

    public function test_npwp_kontak_tersimpan_terenkripsi(): void
    {
        $kontak = Kontak::create(['nama' => 'CV Sumber Tani', 'jenis' => 'pemasok', 'npwp' => '01.234.567.8-901.000']);

        $mentah = DB::connection($kontak->getConnectionName())
            ->table('kontak')->where('id', $kontak->id)->value('npwp');

        $this->assertStringNotContainsString('567.8', $mentah);
        $this->assertSame('01.234.567.8-901.000', $kontak->fresh()->npwp);
    }

    public function test_npwp_usaha_tersimpan_terenkripsi(): void
    {
        $this->aturUsaha(['npwp' => '09.876.543.2-109.000']);

        $mentah = DB::connection($this->usaha->getConnectionName())
            ->table('usaha')->where('id', $this->usaha->id)->value('npwp');

        $this->assertStringNotContainsString('543.2', $mentah);
        $this->assertSame('09.876.543.2-109.000', $this->usaha->fresh()->npwp);
    }

    public function test_kosong_tetap_kosong(): void
    {
        $kas = AkunKas::create(['nama' => 'Dompet digital', 'jenis' => 'ewallet', 'akun_id' => $this->akun('1-1201')]);

        $this->assertNull($kas->fresh()->no_rekening);
    }

    private function akun(string $kode): int
    {
        return Akun::where('kode', $kode)->value('id');
    }
}
