<?php

namespace App\Services;

use App\Tenancy\PengelolaUsaha;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Mengemas seluruh isi pembukuan usaha yang sedang dibuka menjadi satu ZIP.
 *
 * Dipakai oleh "Unduh Semua Data" dan oleh salinan otomatis ke Google Drive
 * pelanggan — keduanya harus menghasilkan isi yang sama persis.
 *
 * Isinya satu CSV per tabel (UTF-8, pemisah titik koma supaya langsung terbuka
 * rapi di Excel berbahasa Indonesia), profil usaha, seluruh lampiran, dan
 * BACA-SAYA.txt. Kolom dan lampiran yang disimpan terenkripsi dibuka lebih
 * dulu, sehingga ZIP ini berisi data polos.
 */
class PaketData
{
    /** Kolom yang disimpan dengan cast 'encrypted', per tabel. */
    private const TERENKRIPSI = [
        'akun_kas' => ['no_rekening'],
        'kontak' => ['npwp'],
    ];

    /** Tabel internal yang tidak ikut: catatan migrasi dan token Google Drive. */
    private const TABEL_DILEWATI = ['migrations', 'salinan_drive'];

    /** Kolom profil usaha (basis data pusat) yang tidak perlu ikut. */
    private const PROFIL_DILEWATI = ['basis_data', 'logo'];

    public function __construct(
        private PengelolaUsaha $pengelola,
        private LampiranService $lampiran,
    ) {}

    /**
     * @return array{berkas: string, nama: string, tabel: int, lampiran: int}
     *         berkas = jalur ZIP sementara (pemanggil wajib menghapusnya)
     */
    public function buat(): array
    {
        $usaha = $this->pengelola->wajib();
        $koneksi = DB::connection('tenant');
        $stempel = now()->format('Y-m-d_His');
        $nama = 'rapikas-'.$usaha->slug.'-'.$stempel;

        $berkas = tempnam(sys_get_temp_dir(), 'unduh');
        $zip = new ZipArchive;
        $zip->open($berkas, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        // Profil usaha dari basis data pusat.
        $profil = collect($usaha->getAttributes())
            ->except(self::PROFIL_DILEWATI)
            ->put('npwp', $usaha->npwp)
            ->all();
        $zip->addFromString("$nama/profil-usaha.csv", $this->csv([$profil]));

        // Satu CSV per tabel pembukuan.
        // Dibatasi tegas ke basis data usaha ini. Tanpa nama skema, daftar tabel
        // bisa ikut memuat basis data lain yang terlihat oleh pengguna MariaDB.
        $tabel = collect(Schema::connection('tenant')->getTableListing($koneksi->getDatabaseName(), schemaQualified: false))
            ->reject(fn ($t) => in_array($t, self::TABEL_DILEWATI, true))
            ->sort()
            ->values();

        $ringkasan = [];
        foreach ($tabel as $t) {
            $baris = $koneksi->table($t)->get()->map(function ($b) use ($t) {
                $b = (array) $b;
                foreach (self::TERENKRIPSI[$t] ?? [] as $kolom) {
                    if (! empty($b[$kolom])) {
                        $b[$kolom] = Crypt::decryptString($b[$kolom]);
                    }
                }

                return $b;
            })->all();

            $kolom = Schema::connection('tenant')->getColumnListing($t);
            $zip->addFromString("$nama/data/$t.csv", $this->csv($baris, $kolom));
            $ringkasan[] = sprintf('  %-24s %6d baris', $t, count($baris));
        }

        // Lampiran (foto nota, faktur, rekening koran), dibuka dari enkripsinya.
        $layanan = $this->lampiran;
        $jumlahLampiran = 0;
        foreach ($layanan->disk()->allFiles() as $f) {
            $zip->addFromString("$nama/lampiran/$f", $layanan->isi($f));
            $jumlahLampiran++;
        }

        $zip->addFromString("$nama/BACA-SAYA.txt", $this->bacaSaya($usaha->nama, $ringkasan, $jumlahLampiran));
        $zip->close();


        return [
            'berkas' => $berkas,
            'nama' => "$nama.zip",
            'tabel' => count($tabel),
            'lampiran' => $jumlahLampiran,
        ];
    }

    /** CSV berpemisah titik koma, UTF-8 dengan BOM agar Excel membaca huruf dengan benar. */
    private function csv(array $baris, ?array $kolom = null): string
    {
        $kolom ??= array_keys($baris[0] ?? []);
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, $kolom, ';', '"', '');
        foreach ($baris as $b) {
            fputcsv($h, array_map(fn ($k) => $this->sel($b[$k] ?? null), $kolom), ';', '"', '');
        }
        rewind($h);
        $isi = stream_get_contents($h);
        fclose($h);

        return $isi;
    }

    private function sel(mixed $nilai): string
    {
        if ($nilai instanceof \DateTimeInterface) {
            return $nilai->format('Y-m-d H:i:s');
        }
        if (is_bool($nilai)) {
            return $nilai ? '1' : '0';
        }
        if (is_array($nilai) || is_object($nilai)) {
            return json_encode($nilai, JSON_UNESCAPED_UNICODE);
        }
        $nilai = (string) $nilai;

        // Cegah injeksi rumus saat CSV dibuka di Excel.
        return Str::startsWith($nilai, ['=', '+', '@']) || (Str::startsWith($nilai, '-') && ! is_numeric($nilai))
            ? "'".$nilai
            : $nilai;
    }

    private function bacaSaya(string $usaha, array $ringkasan, int $lampiran): string
    {
        $waktu = now()->timezone('Asia/Jakarta')->format('d-m-Y H:i').' WIB';

        return <<<TXT
        SALINAN DATA PEMBUKUAN — {$usaha}
        Diunduh dari RapiKas pada {$waktu}

        PENTING: berkas ini berisi data polos, termasuk nomor rekening, NPWP,
        nama dan kontak pelanggan/pemasok, serta foto bukti transaksi. Simpan di
        tempat yang hanya bisa Anda buka, dan jangan kirim lewat grup percakapan.

        Isi:
          profil-usaha.csv   identitas usaha
          data/*.csv         satu berkas per tabel pembukuan (pemisah ; UTF-8)
          lampiran/          {$lampiran} berkas bukti transaksi

        Tabel:
        {$this->gabung($ringkasan)}

        Kolom id dan *_id menghubungkan antartabel, misalnya
        jurnal_baris.jurnal_id -> jurnal.id, jurnal_baris.akun_id -> akun.id.
        Panduan lengkap: https://docs.rapikas.web.id/kenalan/privasi/
        Kontak privasi: rapikas@agung.my.id
        TXT;
    }

    private function gabung(array $baris): string
    {
        return implode("\n", $baris);
    }
}
