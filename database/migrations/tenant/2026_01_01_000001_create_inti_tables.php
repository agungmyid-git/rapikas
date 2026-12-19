<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kerangka pembukuan satu UMKM: pengaturan, tahun buku, periode, penomoran,
 * jejak aktivitas, dan lampiran.
 *
 * Seluruh tabel di folder ini hidup di basis data milik satu usaha saja.
 * Karena itu tidak ada kolom usaha_id di mana pun — pemisahannya terjadi di
 * tingkat basis data, bukan di tingkat baris.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Pengaturan bebas berpasangan kunci-nilai. Dipakai antara lain untuk
        // menunjuk akun bawaan tiap modul, misalnya akun mana yang dipakai
        // sebagai Piutang Usaha saat faktur penjualan diterbitkan.
        Schema::create('pengaturan', function (Blueprint $table) {
            $table->id();
            $table->string('kunci', 60)->unique();
            $table->text('nilai')->nullable();
            $table->string('kelompok', 30)->default('umum');
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        /*
         * Tahun buku.
         *
         * SAK EMKM tidak mewajibkan tahun buku sama dengan tahun takwim, tetapi
         * hampir semua UMKM Indonesia memakainya karena SPT Tahunan mengikuti
         * tahun takwim. Bawaannya begitu; tanggalnya tetap bisa diubah.
         */
        Schema::create('tahun_buku', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 20);                          // "2026"
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('status', 15)->default('terbuka');    // terbuka | ditutup
            $table->boolean('aktif')->default(false);
            $table->timestamp('ditutup_at')->nullable();
            $table->unsignedBigInteger('ditutup_oleh')->nullable();
            $table->timestamps();

            $table->unique('nama');
        });

        /*
         * Periode bulanan.
         *
         * Menutup periode adalah satu-satunya cara mengunci angka yang sudah
         * dilaporkan. Setelah ditutup, jurnal bertanggal di dalamnya tidak bisa
         * dibuat, diubah, atau dibatalkan lagi.
         */
        Schema::create('periode', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tahun_buku_id')->constrained('tahun_buku')->cascadeOnDelete();
            $table->unsignedTinyInteger('bulan');
            $table->string('nama', 30);                          // "Agustus 2026"
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('status', 15)->default('terbuka');
            $table->timestamp('ditutup_at')->nullable();
            $table->unsignedBigInteger('ditutup_oleh')->nullable();
            $table->timestamps();

            $table->unique(['tahun_buku_id', 'bulan']);
            $table->index(['tanggal_mulai', 'tanggal_selesai']);
        });

        /*
         * Penomoran dokumen.
         *
         * Nomor diambil dengan mengunci baris (SELECT ... FOR UPDATE), bukan
         * dengan menghitung MAX(nomor) — dua kasir yang menyimpan faktur pada
         * detik yang sama tidak boleh mendapat nomor yang sama.
         */
        Schema::create('nomor_urut', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 30);                         // jurnal | penjualan | pembelian | ...
            $table->unsignedSmallInteger('tahun');
            $table->unsignedSmallInteger('bulan')->nullable();   // null: urut per tahun
            $table->string('awalan', 20)->default('');           // "FJ"
            $table->unsignedInteger('urutan')->default(0);
            $table->unsignedTinyInteger('panjang')->default(4);  // 0001
            $table->timestamps();

            $table->unique(['jenis', 'tahun', 'bulan']);
        });

        // Jejak siapa mengubah apa. user_id menunjuk ke basis data pusat, jadi
        // tidak bisa dijadikan foreign key; nama pengguna disalin agar jejaknya
        // tetap terbaca walau akunnya kelak dihapus.
        Schema::create('log_aktivitas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_nama')->nullable();
            $table->string('aksi', 30);                          // dibuat | diubah | diposting | dibatalkan | dihapus
            $table->string('keterangan');
            $table->string('objek_jenis')->nullable();
            $table->unsignedBigInteger('objek_id')->nullable();
            $table->json('sebelum')->nullable();
            $table->json('sesudah')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['objek_jenis', 'objek_id']);
            $table->index('created_at');
        });

        // Bukti transaksi: foto nota, rekening koran, faktur pemasok.
        Schema::create('lampiran', function (Blueprint $table) {
            $table->id();
            $table->string('objek_jenis');
            $table->unsignedBigInteger('objek_id');
            $table->string('nama_berkas');
            $table->string('jalur');
            $table->string('tipe_mime', 100)->nullable();
            $table->unsignedInteger('ukuran')->default(0);
            $table->unsignedBigInteger('diunggah_oleh')->nullable();
            $table->timestamps();

            $table->index(['objek_jenis', 'objek_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lampiran');
        Schema::dropIfExists('log_aktivitas');
        Schema::dropIfExists('nomor_urut');
        Schema::dropIfExists('periode');
        Schema::dropIfExists('tahun_buku');
        Schema::dropIfExists('pengaturan');
    }
};
