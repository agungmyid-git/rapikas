<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Membangkitkan seluruh berkas gambar dari satu logo sumber.
 *
 * Sumbernya resources/gambar/logo-asli.png. Semua turunannya — lambang persegi,
 * versi terang untuk latar gelap, dan favicon — dihasilkan dari sana, tidak
 * disunting satu per satu. Kalau logonya kelak diganti, cukup timpa berkas
 * sumbernya lalu jalankan perintah ini; tidak ada berkas turunan yang perlu
 * diingat dan tidak ada yang tertinggal memakai logo lama.
 *
 * Berkas yang dihasilkan masuk ke public/gambar dan boleh ikut repositori:
 * ia bagian dari tampilan, bukan data.
 */
class BuatAsetLogo extends Command
{
    protected $signature = 'rapikas:aset-logo {--sumber=resources/gambar/logo-asli.png}';

    protected $description = 'Membangkitkan lambang, versi terang, dan favicon dari logo sumber';

    /*
     * Warna resmi RapiKas, diambil langsung dari piksel logo sumber:
     *
     *   #024C9D  biru lambang
     *   #013D83  biru wordmark "Rapi"
     *   #38A63F  hijau kaki lambang dan wordmark "Kas"
     *   #07355D  navy tagline
     *
     * Angka-angka itu juga yang menjadi jangkar skala warna di app.css.
     */

    public function handle(): int
    {
        $sumber = base_path($this->option('sumber'));

        if (! is_file($sumber)) {
            $this->error("Logo sumber tidak ditemukan: {$sumber}");

            return self::FAILURE;
        }

        $asli = imagecreatefrompng($sumber);
        imagealphablending($asli, false);
        imagesavealpha($asli, true);

        $asli = $this->ratakan($asli);

        $tujuan = public_path('gambar');

        if (! is_dir($tujuan)) {
            mkdir($tujuan, 0775, true);
        }

        // Gambar sumber punya banyak ruang kosong di kiri-kanan. Dipangkas
        // supaya tata letaknya bisa mengandalkan ukuran gambar apa adanya,
        // tanpa menebak berapa margin yang harus dikompensasi lewat CSS.
        $penuh = $this->pangkas($asli);
        $lambang = $this->pangkas($asli, batasBawah: 0.56);

        $this->simpan($this->skala($penuh, lebar: 640), "{$tujuan}/rapikas-penuh.png", 'lockup penuh');
        $this->simpan($this->skala($this->persegikan($lambang), lebar: 384), "{$tujuan}/rapikas-lambang.png", 'lambang');

        // Versi terang untuk latar biru tua: biru diputihkan, hijau dicerahkan
        // secukupnya agar tetap terbaca tanpa menyilaukan.
        $this->simpan(
            $this->skala($this->persegikan($this->keTerang($lambang)), lebar: 384),
            "{$tujuan}/rapikas-lambang-terang.png",
            'lambang versi terang',
        );

        $this->simpan(
            $this->skala($this->keTerang($penuh), lebar: 640),
            "{$tujuan}/rapikas-penuh-terang.png",
            'lockup versi terang',
        );

        // Favicon dari lambang persegi. Dua ukuran: 48 piksel untuk tab
        // peramban, 180 untuk pintasan layar utama di ponsel.
        $persegi = $this->persegikan($lambang, isi: 0.86);

        $this->simpan($this->skala($persegi, lebar: 48), public_path('favicon.png'), 'favicon 48');
        $this->simpan($this->skala($persegi, lebar: 180), public_path('favicon-180.png'), 'favicon 180');

        // Sebagian peramban dan pembaca umpan meminta /favicon.ico tanpa
        // membaca deklarasi di <head>. Laravel menyediakannya sebagai berkas
        // kosong; dibiarkan begitu, mereka menampilkan ikon kosong.
        $this->tulisIco($persegi, [16, 32, 48], public_path('favicon.ico'));

        $this->newLine();
        $this->info('Selesai. Jalankan npm run build bila ada perubahan gaya yang menyertainya.');

        return self::SUCCESS;
    }

    /**
     * Menulis favicon.ico berisi beberapa ukuran sekaligus.
     *
     * Format ICO sejak Windows Vista membolehkan muatannya berupa PNG apa
     * adanya, jadi tidak perlu menyusun bitmap mentah: cukup kepala direktori
     * lalu berkas-berkas PNG-nya disambung.
     *
     * @param  array<int,int>  $ukuran
     */
    private function tulisIco(\GdImage $persegi, array $ukuran, string $berkas): void
    {
        $muatan = [];

        foreach ($ukuran as $sisi) {
            ob_start();
            imagepng($this->skala($persegi, lebar: $sisi), null, 9);
            $muatan[$sisi] = ob_get_clean();
        }

        // Kepala direktori: 6 bita, lalu 16 bita untuk tiap gambar.
        $isi = pack('vvv', 0, 1, count($muatan));
        $geser = 6 + 16 * count($muatan);

        foreach ($muatan as $sisi => $png) {
            $isi .= pack(
                'CCCCvvVV',
                $sisi >= 256 ? 0 : $sisi,   // 0 berarti 256 menurut spesifikasinya
                $sisi >= 256 ? 0 : $sisi,
                0,                          // jumlah warna palet: 0 untuk warna penuh
                0,                          // cadangan
                1,                          // bidang warna
                32,                         // bita per piksel
                strlen($png),
                $geser,
            );

            $geser += strlen($png);
        }

        file_put_contents($berkas, $isi.implode('', $muatan));

        $this->line(sprintf(
            '  <fg=green>ok</>  %-28s %s  %s',
            'favicon.ico',
            implode('/', $ukuran).' px',
            $this->ukuran($berkas),
        ));
    }

    // ---------------------------------------------------------------- privat

    /**
     * Memangkas ruang kosong di sekeliling gambar.
     *
     * @param  float  $batasBawah  Bila diisi, hanya bagian atas gambar sebesar
     *                             pecahan ini yang diperhitungkan — dipakai untuk
     *                             mengambil lambangnya saja, tanpa wordmark.
     * @param  float  $sisa  Ruang tepi yang disisakan, sebagai pecahan dari
     *                       sisi terpanjang. Tanpa ini logonya menempel persis
     *                       di tepi berkas dan terbaca seperti terpotong.
     */
    private function pangkas(\GdImage $im, float $batasBawah = 1.0, float $sisa = 0.03): \GdImage
    {
        $w = imagesx($im);
        $h = (int) (imagesy($im) * $batasBawah);

        $x1 = $w;
        $y1 = $h;
        $x2 = 0;
        $y2 = 0;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (! $this->berisi($im, $x, $y)) {
                    continue;
                }

                $x1 = min($x1, $x);
                $x2 = max($x2, $x);
                $y1 = min($y1, $y);
                $y2 = max($y2, $y);
            }
        }

        $lebar = $x2 - $x1 + 1;
        $tinggi = $y2 - $y1 + 1;
        $tepi = (int) round(max($lebar, $tinggi) * $sisa);

        return $this->potong(
            $im,
            max(0, $x1 - $tepi),
            max(0, $y1 - $tepi),
            min(imagesx($im) - max(0, $x1 - $tepi), $lebar + $tepi * 2),
            min(imagesy($im) - max(0, $y1 - $tepi), $tinggi + $tepi * 2),
        );
    }

    /**
     * Meratakan warna ke palet resmi.
     *
     * Logo sumbernya dihasilkan mesin dan bidang warnanya tidak benar-benar
     * rata: satu petak biru 60x40 piksel saja memuat lima puluh warna yang
     * berbeda tipis. Mata tidak melihatnya, tetapi PNG tidak bisa memampatkan
     * derau seperti itu — berkasnya membengkak enam kali lipat untuk gambar
     * yang sebenarnya cuma tiga warna.
     *
     * Perataan ini menyelesaikan dua hal sekaligus: berkasnya mengecil, dan
     * warna yang terpakai menjadi persis warna resmi, bukan hampiran mesin.
     *
     * Alpha dipertahankan apa adanya. Tepi huruf pada logo ini dihaluskan lewat
     * alpha, bukan lewat gradasi warna, sehingga menyeragamkan warnanya tidak
     * membuat tepinya bergerigi.
     */
    private function ratakan(\GdImage $im): \GdImage
    {
        $palet = [
            [0x02, 0x4C, 0x9D],   // biru lambang
            [0x01, 0x3D, 0x83],   // biru wordmark
            [0x38, 0xA6, 0x3F],   // hijau
            [0x07, 0x35, 0x5D],   // navy tagline
        ];

        $w = imagesx($im);
        $h = imagesy($im);

        $baru = imagecreatetruecolor($w, $h);
        imagealphablending($baru, false);
        imagesavealpha($baru, true);

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($im, $x, $y);
                $a = ($c >> 24) & 0x7F;

                if ($a >= 127) {
                    imagesetpixel($baru, $x, $y, imagecolorallocatealpha($baru, 0, 0, 0, 127));

                    continue;
                }

                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;

                $terdekat = $palet[0];
                $jarakTerkecil = PHP_INT_MAX;

                foreach ($palet as $p) {
                    $jarak = ($r - $p[0]) ** 2 + ($g - $p[1]) ** 2 + ($b - $p[2]) ** 2;

                    if ($jarak < $jarakTerkecil) {
                        $jarakTerkecil = $jarak;
                        $terdekat = $p;
                    }
                }

                imagesetpixel($baru, $x, $y, imagecolorallocatealpha($baru, $terdekat[0], $terdekat[1], $terdekat[2], $a));
            }
        }

        return $baru;
    }

    /** Piksel dianggap berisi bila tidak tembus dan tidak putih. */
    private function berisi(\GdImage $im, int $x, int $y): bool
    {
        $c = imagecolorat($im, $x, $y);

        if ((($c >> 24) & 0x7F) > 40) {
            return false;
        }

        return ! ((($c >> 16) & 0xFF) > 235 && (($c >> 8) & 0xFF) > 235 && ($c & 0xFF) > 235);
    }

    private function potong(\GdImage $im, int $x, int $y, int $w, int $h): \GdImage
    {
        $baru = imagecreatetruecolor($w, $h);
        imagealphablending($baru, false);
        imagesavealpha($baru, true);
        imagefill($baru, 0, 0, imagecolorallocatealpha($baru, 0, 0, 0, 127));
        imagecopy($baru, $im, 0, 0, $x, $y, $w, $h);

        return $baru;
    }

    /** Menaruh gambar di tengah kanvas persegi, supaya favicon tidak gepeng. */
    private function persegikan(\GdImage $im, float $isi = 1.0): \GdImage
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $sisi = (int) (max($w, $h) / $isi);

        $baru = imagecreatetruecolor($sisi, $sisi);
        imagealphablending($baru, false);
        imagesavealpha($baru, true);
        imagefill($baru, 0, 0, imagecolorallocatealpha($baru, 0, 0, 0, 127));
        imagealphablending($baru, true);
        imagecopy($baru, $im, (int) (($sisi - $w) / 2), (int) (($sisi - $h) / 2), 0, 0, $w, $h);

        return $baru;
    }

    /**
     * Versi untuk latar gelap.
     *
     * Biru diganti putih dan hijau dicerahkan. Penggantiannya menurut kedekatan
     * warna, bukan kesamaan persis, supaya piksel tepi yang sudah tercampur
     * (anti-aliasing) ikut berganti — kalau tidak, lambangnya akan bertepi
     * biru tua yang lenyap di atas latar biru tua.
     */
    private function keTerang(\GdImage $im): \GdImage
    {
        $w = imagesx($im);
        $h = imagesy($im);

        $baru = imagecreatetruecolor($w, $h);
        imagealphablending($baru, false);
        imagesavealpha($baru, true);

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($im, $x, $y);
                $a = ($c >> 24) & 0x7F;
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;

                if ($a > 120) {
                    imagesetpixel($baru, $x, $y, imagecolorallocatealpha($baru, 0, 0, 0, 127));

                    continue;
                }

                [$nr, $ng, $nb] = $this->hijau($r, $g, $b)
                    ? [0x7E, 0xD3, 0x86]      // hijau dicerahkan
                    : [0xFF, 0xFF, 0xFF];     // sisanya menjadi putih

                imagesetpixel($baru, $x, $y, imagecolorallocatealpha($baru, $nr, $ng, $nb, $a));
            }
        }

        return $baru;
    }

    /**
     * Apakah sebuah piksel bernuansa hijau.
     *
     * Diperiksa dari dominasi kanal hijau, bukan dari jarak ke warna acuan:
     * piksel tepi hasil penghalusan bisa jauh lebih terang daripada hijau
     * aslinya tetapi tetap harus diperlakukan sebagai hijau.
     */
    private function hijau(int $r, int $g, int $b): bool
    {
        return $g > $r + 25 && $g > $b + 25;
    }

    private function skala(\GdImage $im, int $lebar): \GdImage
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $tinggi = max(1, (int) round($h * $lebar / $w));

        $baru = imagecreatetruecolor($lebar, $tinggi);
        imagealphablending($baru, false);
        imagesavealpha($baru, true);
        imagefill($baru, 0, 0, imagecolorallocatealpha($baru, 0, 0, 0, 127));
        imagecopyresampled($baru, $im, 0, 0, 0, 0, $lebar, $tinggi, $w, $h);

        return $baru;
    }

    private function simpan(\GdImage $im, string $berkas, string $sebutan): void
    {
        imagepng($im, $berkas, 9);

        $this->line(sprintf(
            '  <fg=green>ok</>  %-28s %dx%d  %s',
            $sebutan,
            imagesx($im),
            imagesy($im),
            $this->ukuran($berkas),
        ));
    }

    private function ukuran(string $berkas): string
    {
        $b = filesize($berkas) ?: 0;

        return $b >= 1024 ? round($b / 1024).' KB' : $b.' B';
    }
}
