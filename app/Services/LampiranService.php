<?php

namespace App\Services;

use App\Models\AsetTetap;
use App\Models\Barang;
use App\Models\Jurnal;
use App\Models\Lampiran;
use App\Models\Pembayaran;
use App\Models\Pembelian;
use App\Models\Penjualan;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Models\TransaksiKas;
use App\Services\Exceptions\GalatPembukuan;
use App\Tenancy\PengelolaUsaha;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Bukti transaksi yang diunggah: foto nota, rekening koran, faktur pemasok.
 *
 * Berkasnya tidak disimpan di dalam public/. Isinya urusan dagang orang — harga
 * beli, nama pelanggan, nomor rekening — dan tidak boleh bisa diambil siapa pun
 * yang menebak alamatnya. Semuanya dilayani lewat controller yang hanya
 * menemukan lampiran milik usaha yang sedang dibuka.
 *
 * Pemisahan antar usaha mengikuti cara yang sama dengan basis datanya: tiap
 * usaha punya direktorinya sendiri, dan akar disk-nya diarahkan saat berjalan
 * oleh PengelolaUsaha. Bukan disaring, melainkan memang tidak terjangkau.
 *
 * Lampiran adalah bukti, bukan pembukuan. Ia tidak pernah mengubah satu angka
 * pun; menghapusnya tidak menyentuh jurnal mana pun. Karena itu ia boleh
 * dihapus meski dokumennya sudah diposting — yang tidak boleh justru
 * sebaliknya: memposting tanpa pernah menyimpan buktinya.
 *
 * Isi berkas disimpan TERENKRIPSI (APP_KEY, AES-256-CBC + MAC) sejak
 * 19 Desember 2026. Siapa pun yang mendapat salinan direktori lampiran — dari
 * server, salinan disk, atau cadangan — hanya mendapat sampah. Berkas lama yang
 * masih polos tetap terbaca: isi() mencoba membuka, dan bila bukan teks
 * terenkripsi, mengembalikannya apa adanya.
 */
class LampiranService
{
    /** Berkas yang masuk akal sebagai bukti transaksi. */
    public const TIPE = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public const UKURAN_MAKSIMUM = 5 * 1024 * 1024;   // 5 MB

    public const JUMLAH_MAKSIMUM = 10;

    /**
     * Dokumen yang boleh dilampiri.
     *
     * Daftar tertutup, bukan sembarang model. Nama kelasnya masuk ke basis data
     * dan dipakai kembali untuk mencari objeknya; menerima apa saja berarti
     * menerima nama kelas dari luar dan memuatnya.
     */
    public const DAPAT_DILAMPIRI = [
        'TransaksiKas' => TransaksiKas::class,
        'Penjualan' => Penjualan::class,
        'Pembelian' => Pembelian::class,
        'Pembayaran' => Pembayaran::class,
        'Jurnal' => Jurnal::class,
        'ReturPenjualan' => ReturPenjualan::class,
        'ReturPembelian' => ReturPembelian::class,
        'AsetTetap' => AsetTetap::class,
        'Barang' => Barang::class,
    ];

    public function __construct(
        private PengelolaUsaha $pengelola,
        private PencatatAktivitas $pencatat,
    ) {}

    /** Disk lampiran usaha yang sedang dibuka. */
    public function disk()
    {
        // Memastikan ada usaha terbuka sebelum menyentuh berkas apa pun. Tanpa
        // ini, akar disk-nya masih menunjuk direktori induk dan berkas seluruh
        // usaha berada dalam satu jangkauan.
        $this->pengelola->wajib();

        return Storage::disk('lampiran');
    }

    /** @return Collection<int,Lampiran> */
    public function untuk(Model $objek): Collection
    {
        return Lampiran::where('objek_jenis', class_basename($objek))
            ->where('objek_id', $objek->getKey())
            ->orderBy('id')
            ->get();
    }

    public function unggah(Model $objek, UploadedFile $berkas): Lampiran
    {
        $jenis = class_basename($objek);

        if (! array_key_exists($jenis, self::DAPAT_DILAMPIRI)) {
            throw new GalatPembukuan("Dokumen jenis {$jenis} tidak menerima lampiran.");
        }

        $this->periksa($objek, $berkas);

        $mime = $berkas->getMimeType();
        $tahun = now()->format('Y');

        // Nama berkas dibangkitkan, bukan memakai nama unggahannya. Nama dari
        // luar bisa memuat jalur, huruf yang tidak sah di sistem berkas, atau
        // menabrak berkas lain yang kebetulan bernama sama.
        $jalur = sprintf('%s/%s/%s.%s', $tahun, $jenis, Str::uuid(), self::TIPE[$mime]);

        $this->disk()->put($jalur, Crypt::encryptString($berkas->getContent()));

        $lampiran = Lampiran::create([
            'objek_jenis' => $jenis,
            'objek_id' => $objek->getKey(),
            'nama_berkas' => $this->namaAman($berkas->getClientOriginalName()),
            'jalur' => $jalur,
            'tipe_mime' => $mime,
            'ukuran' => $berkas->getSize(),
            'diunggah_oleh' => Auth::id(),
        ]);

        $this->pencatat->catat(
            'dibuat',
            "Melampirkan {$lampiran->nama_berkas} pada {$jenis} #{$objek->getKey()}",
            $objek,
        );

        return $lampiran;
    }

    public function hapus(Lampiran $lampiran): void
    {
        $disk = $this->disk();

        if ($disk->exists($lampiran->jalur)) {
            $disk->delete($lampiran->jalur);
        }

        $nama = $lampiran->nama_berkas;
        $jenis = $lampiran->objek_jenis;
        $id = $lampiran->objek_id;

        $lampiran->delete();

        $this->pencatat->catat('dihapus', "Menghapus lampiran {$nama} dari {$jenis} #{$id}");
    }

    /**
     * Isi asli sebuah berkas lampiran, sudah dibuka enkripsinya.
     *
     * Berkas polos dari masa sebelum enkripsi dikembalikan apa adanya. Teks
     * terenkripsi Laravel selalu base64 dari JSON ("eyJ..."); foto dan PDF
     * tidak pernah berawal begitu, sehingga keduanya tidak tertukar.
     */
    public function isi(string $jalur): string
    {
        $mentah = $this->disk()->get($jalur);

        if (! str_starts_with($mentah, 'eyJ')) {
            return $mentah;
        }

        try {
            return Crypt::decryptString($mentah);
        } catch (DecryptException) {
            return $mentah;
        }
    }

    /** Objek yang dilampiri, dicari lewat daftar tertutup di atas. */
    public function objek(Lampiran $lampiran): ?Model
    {
        $kelas = self::DAPAT_DILAMPIRI[$lampiran->objek_jenis] ?? null;

        return $kelas ? $kelas::find($lampiran->objek_id) : null;
    }

    /** Membuang seluruh lampiran sebuah dokumen. Dipakai saat draf dihapus. */
    public function hapusUntuk(Model $objek): void
    {
        foreach ($this->untuk($objek) as $lampiran) {
            $this->hapus($lampiran);
        }
    }

    // ---------------------------------------------------------------- privat

    private function periksa(Model $objek, UploadedFile $berkas): void
    {
        if (! $berkas->isValid()) {
            throw new GalatPembukuan('Berkasnya gagal terunggah. Coba ulangi.');
        }

        $mime = $berkas->getMimeType();

        if (! array_key_exists($mime, self::TIPE)) {
            throw new GalatPembukuan(
                'Lampiran hanya boleh berupa foto (JPG, PNG, WEBP) atau berkas PDF. '
                .'Foto nota dari kamera ponsel sudah termasuk.'
            );
        }

        if ($berkas->getSize() > self::UKURAN_MAKSIMUM) {
            throw new GalatPembukuan(
                'Berkasnya terlalu besar — batasnya 5 MB. Foto dari ponsel biasanya jauh di bawah itu; '
                .'bila lebih, kecilkan dahulu ukurannya.'
            );
        }

        if ($this->untuk($objek)->count() >= self::JUMLAH_MAKSIMUM) {
            throw new GalatPembukuan(
                'Satu dokumen paling banyak menampung '.self::JUMLAH_MAKSIMUM.' lampiran. '
                .'Hapus salah satu yang lama bila memang perlu menambah.'
            );
        }
    }

    /** Nama asli disimpan hanya untuk ditampilkan; jalurnya tidak memakainya. */
    private function namaAman(string $nama): string
    {
        return Str::limit(preg_replace('/[^\w\s.\-()]+/u', '', $nama) ?: 'lampiran', 150, '');
    }
}
