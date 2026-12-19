<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Menjaga agar tidak ada <form> di dalam <form>.
 *
 * HTML tidak mengizinkannya: browser membuang tag yang di dalam, dan segala
 * isinya — termasuk input tersembunyi seperti _method — menjadi bagian
 * formulir luar. Tombol yang tampaknya milik formulir kecil itu lalu mengirim
 * formulir besar yang membungkusnya.
 *
 * Di halaman profil RapiKas, tombol "Buka" sebuah usaha pernah berada di dalam
 * formulir profil. Menekannya menyimpan profil alih-alih membuka usahanya.
 * Pada sistem saudaranya, FINURA, pola yang sama berakibat jauh lebih buruk:
 * _method="DELETE" milik tombol Hapus terbawa ke formulir luar dan menang atas
 * PUT, sehingga menekan **Simpan** menghapus datanya. Tiga pengguna hilang
 * dari produksi sebelum sebabnya ketahuan.
 *
 * Cara yang benar: formulir kecil diletakkan di luar, dan tombolnya menunjuk
 * ke sana lewat atribut `form`.
 */
class FormulirTidakBersarangTest extends TestCase
{
    public function test_tidak_ada_formulir_di_dalam_formulir(): void
    {
        $akar = dirname(__DIR__, 2).'/resources/views';
        $pelanggaran = [];
        $takSeimbang = [];
        $diperiksa = 0;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($akar)
        );

        foreach ($iterator as $item) {
            if (! $item->isFile() || ! str_ends_with($item->getFilename(), '.blade.php')) {
                continue;
            }

            $diperiksa++;
            $nama = str_replace('\\', '/', substr($item->getPathname(), strlen($akar) + 1));
            $isi = file_get_contents($item->getPathname());

            preg_match_all('/<form\b|<\/form>/', $isi, $cocok, PREG_OFFSET_CAPTURE);

            $kedalaman = 0;

            foreach ($cocok[0] as [$tag, $posisi]) {
                $kedalaman += $tag === '</form>' ? -1 : 1;

                if ($kedalaman > 1) {
                    $pelanggaran[] = $nama.':'.(substr_count(substr($isi, 0, $posisi), "\n") + 1);
                    break;
                }
            }

            if ($kedalaman !== 0) {
                $takSeimbang[] = $nama;
            }
        }

        // Kalau pemindaiannya sendiri yang rusak — jalur salah, misalnya — tes
        // ini akan lulus tanpa memeriksa apa pun. Jadi jumlahnya ikut diperiksa.
        $this->assertGreaterThan(50, $diperiksa, 'Berkas tampilan hampir tidak ada yang terbaca; pemindaiannya yang keliru.');

        $this->assertSame([], $pelanggaran,
            'Ada <form> di dalam <form>. Browser membuang tag yang di dalam, dan isinya '
            .'terbawa ke formulir luar sehingga tombolnya mengirim formulir yang salah. '
            .'Letakkan formulir itu di luar, lalu tunjuk dari tombolnya dengan atribut form="...".');

        $this->assertSame([], $takSeimbang, 'Jumlah <form> dan </form> tidak seimbang.');
    }
}
