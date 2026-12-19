<?php

namespace App\Console\Commands;

use App\Models\LogPusat;
use App\Models\Usaha;
use App\Tenancy\PengelolaUsaha;
use App\Tenancy\PenyediaUsaha;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Membuang sebuah UMKM dari portal beserta seluruh pembukuannya.
 *
 * Ini satu-satunya jalan yang benar-benar menghapus, dan sengaja hanya ada di
 * baris perintah. Menutup pembukuan lewat web hanya menyembunyikannya — yang
 * dilakukan di sini adalah DROP DATABASE atas seluruh tabel berisi jurnal,
 * faktur, dan kartu stok, ditambah membuang direktori foto notanya. Tidak ada
 * tong sampah dan tidak ada pembatalan.
 *
 * Karena itu ada tiga penjaga, dan ketiganya disengaja:
 *
 *   1. Nama usahanya harus diketik ulang persis. Slug bisa salah ketik tanpa
 *      terasa; nama yang harus dieja ulang memaksa orangnya membaca dahulu
 *      usaha mana yang sedang ia hapus.
 *   2. Cadangan dibuat lebih dahulu, dan penghapusan dibatalkan bila
 *      cadangannya gagal. Permintaan "hapus data saya" tidak jarang disusul
 *      "tolong kembalikan" dari orang yang sama beberapa hari kemudian.
 *   3. Yang akan dibuang dilaporkan satu per satu sebelum ditanya, bukan
 *      sesudah.
 *
 * Jejaknya tetap ditulis di log pusat. Kolom usaha_id ikut kosong begitu
 * barisnya hilang, jadi nama dan basis datanya disimpan di dalam keterangan —
 * pertanyaan "usaha itu ke mana?" harus punya jawaban setahun kemudian.
 */
class HapusUsaha extends Command
{
    protected $signature = 'rapikas:hapus-usaha
                            {slug : Slug usaha yang hendak dihapus}
                            {--konfirmasi= : Nama usaha, untuk menjalankan tanpa tanya jawab}
                            {--tanpa-cadangan : Lewati pencadangan — hanya bila cadangannya sudah ada}
                            {--tujuan= : Direktori cadangan, bawaan storage/app/cadangan}
                            {--mysqldump= : Jalur mysqldump bila tidak ada di PATH}';

    protected $description = 'Menghapus sebuah usaha beserta seluruh pembukuannya — tidak dapat dibatalkan';

    public function __construct(
        private PenyediaUsaha $penyedia,
        private PengelolaUsaha $pengelola,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $usaha = Usaha::where('slug', $this->argument('slug'))->first();

        if (! $usaha) {
            $this->error('Tidak ada usaha dengan slug "'.$this->argument('slug').'".');
            $this->line('Slug yang terdaftar: '.Usaha::orderBy('nama')->pluck('slug')->join(', '));

            return self::FAILURE;
        }

        $lampiran = $this->pengelola->akarLampiran($usaha);
        $adaBasis = $this->penyedia->basisDataAda($usaha->basis_data);

        $this->newLine();
        $this->line('  Yang akan dihapus:');
        $this->line('    Usaha         '.$usaha->nama);
        $this->line('    Basis data    '.$usaha->basis_data.($adaBasis ? '' : '  (sudah tidak ada)'));
        $this->line('    Lampiran      '.$lampiran.(is_dir($lampiran) ? '' : '  (kosong)'));
        $this->line('    Pengguna      '.$usaha->pengguna()->count().' orang kehilangan aksesnya');
        $this->line('    Terdaftar     '.$usaha->created_at?->format('d/m/Y'));
        $this->newLine();
        $this->warn('  Tidak dapat dibatalkan.');
        $this->newLine();

        if (! $this->ditegaskan($usaha)) {
            return self::FAILURE;
        }

        if (! $this->option('tanpa-cadangan') && ! $this->cadangkan($usaha, $lampiran)) {
            $this->error('Pencadangan gagal, jadi penghapusan dibatalkan.');
            $this->line('Perbaiki dahulu, atau jalankan dengan --tanpa-cadangan bila cadangannya memang sudah ada.');

            return self::FAILURE;
        }

        // Jejaknya ditulis lebih dahulu. Ditulis sesudahnya, kegagalan di
        // tengah jalan akan meninggalkan usaha yang setengah terhapus tanpa
        // catatan apa pun tentang siapa yang memulainya.
        LogPusat::create([
            'usaha_id' => null,
            'user_id' => null,
            'aksi' => 'usaha_dihapus',
            'keterangan' => 'Usaha '.$usaha->nama.' dihapus beserta seluruh pembukuannya',
            'data' => [
                'slug' => $usaha->slug,
                'basis_data' => $usaha->basis_data,
                'dicadangkan' => ! $this->option('tanpa-cadangan'),
            ],
        ]);

        $this->penyedia->hapusBasisData($usaha);
        $this->line('  <fg=green>ok</>  basis data '.$usaha->basis_data.' dibuang');

        if (is_dir($lampiran)) {
            File::deleteDirectory($lampiran);
            $this->line('  <fg=green>ok</>  direktori lampiran dibuang');
        }

        $nama = $usaha->nama;
        $usaha->delete();   // keanggotaannya ikut terbawa lewat cascade
        $this->line('  <fg=green>ok</>  pendaftarannya dibuang dari basis data pusat');

        $this->newLine();
        $this->info("Usaha {$nama} sudah tidak ada di portal ini.");

        return self::SUCCESS;
    }

    /**
     * Meminta nama usahanya diketik ulang.
     *
     * Di lingkungan tanpa terminal — cron, penyebaran otomatis — pertanyaan
     * tidak pernah bisa dijawab dan perintahnya akan menggantung tanpa pesan.
     * Karena itu jawabannya harus bisa dititipkan lewat --konfirmasi.
     */
    private function ditegaskan(Usaha $usaha): bool
    {
        $jawab = $this->option('konfirmasi');

        if ($jawab === null) {
            if (! $this->input->isInteractive()) {
                $this->error('Perintah ini menuntut penegasan.');
                $this->line('Jalankan dengan --konfirmasi="'.$usaha->nama.'" bila memang itu yang dimaksud.');

                return false;
            }

            $jawab = $this->ask('Ketik nama usahanya persis untuk melanjutkan');
        }

        if (trim((string) $jawab) !== $usaha->nama) {
            $this->error('Yang diketik bukan "'.$usaha->nama.'". Tidak ada yang dihapus.');

            return false;
        }

        return true;
    }

    /** Mencadangkan usaha ini saja — basis data dan lampirannya. */
    private function cadangkan(Usaha $usaha, string $lampiran): bool
    {
        $dasar = rtrim($this->option('tujuan') ?: storage_path('app/cadangan'), '/\\');
        $dir = $dasar.DIRECTORY_SEPARATOR.'sebelum-hapus_'.$usaha->slug.'_'.now()->format('Y-m-d_His');

        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->line('  <fg=red>GAGAL</> membuat direktori '.$dir);

            return false;
        }

        if ($this->penyedia->basisDataAda($usaha->basis_data)) {
            $basis = config('database.connections.pusat');
            $berkas = $dir.DIRECTORY_SEPARATOR.$usaha->basis_data.'.sql';

            $hasil = Process::timeout(600)->run(array_filter([
                $this->option('mysqldump') ?: 'mysqldump',
                '--host='.$basis['host'],
                '--port='.$basis['port'],
                '--user='.$basis['username'],
                $basis['password'] !== '' ? '--password='.$basis['password'] : null,
                '--single-transaction',   // konsisten tanpa mengunci tabel
                '--routines',
                '--default-character-set=utf8mb4',
                '--result-file='.$berkas,
                $usaha->basis_data,
            ]));

            if (! $hasil->successful() || ! is_file($berkas)) {
                $this->line('  <fg=red>GAGAL</> mencadangkan basis datanya');
                $this->line('        '.trim($hasil->errorOutput() ?: $hasil->output()));

                return false;
            }

            $this->line('  <fg=green>ok</>  basis data dicadangkan');
        }

        if (is_dir($lampiran) && ! File::copyDirectory($lampiran, $dir.DIRECTORY_SEPARATOR.'lampiran')) {
            $this->line('  <fg=red>GAGAL</> menyalin lampirannya');

            return false;
        }

        $this->line('  <fg=green>ok</>  cadangan di '.$dir);

        // Cadangan ini tidak ikut naik ke Google Drive. Skrip cadangan malam
        // hanya mengunggah satu direktori — yang paling baru saat ia berjalan,
        // yaitu buatannya sendiri. Padahal justru cadangan inilah yang paling
        // mungkin dicari orang, sebab diambil tepat sebelum sesuatu dihapus
        // selamanya. Karena itu dikatakan apa adanya, bukan didiamkan.
        $this->line('        <fg=yellow>Cadangan ini hanya ada di mesin ini</> — tidak ikut disalin ke luar tapak.');
        $this->line('        Salin sendiri ke tempat lain sebelum mengandalkannya.');

        return true;
    }
}
