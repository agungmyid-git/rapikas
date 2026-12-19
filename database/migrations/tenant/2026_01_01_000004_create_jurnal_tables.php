<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jurnal dan barisnya — satu-satunya tempat angka pembukuan berada.
 *
 * Tidak ada tabel saldo di RapiKas. Saldo akun, laba rugi, dan posisi keuangan
 * seluruhnya dihitung ulang dari tabel jurnal_baris. Cara ini lebih lambat
 * daripada menyimpan saldo, tetapi menutup satu jenis kesalahan yang mahal:
 * saldo tersimpan yang tidak lagi cocok dengan jurnal pembentuknya, tanpa ada
 * cara memutuskan mana di antara keduanya yang benar.
 *
 * Jurnal yang sudah diposting tidak pernah dihapus. Ia hanya bisa dibatalkan,
 * dengan alasan tertulis, dan tetap tampil sebagai jejak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jurnal', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->date('tanggal');

            // umum | kas_masuk | kas_keluar | penjualan | pembelian |
            // pembayaran | penyesuaian | penyusutan | saldo_awal | penutup
            $table->string('jenis', 20)->default('umum');

            $table->foreignId('periode_id')->nullable()->constrained('periode')->nullOnDelete();
            $table->string('referensi', 60)->nullable();        // nomor nota pemasok, dsb.
            $table->string('keterangan')->nullable();

            /*
             * Dokumen asal, kalau jurnal ini dibentuk otomatis. Jurnal yang
             * punya sumber tidak boleh diubah lewat layar jurnal — perubahannya
             * harus lewat dokumennya, supaya dokumen dan jurnalnya tidak pernah
             * bercerita berbeda.
             */
            $table->string('sumber_jenis', 40)->nullable();
            $table->unsignedBigInteger('sumber_id')->nullable();

            $table->decimal('total_debit', 18, 2)->default(0);
            $table->decimal('total_kredit', 18, 2)->default(0);

            $table->string('status', 15)->default('draf');      // draf | diposting | dibatalkan

            $table->unsignedBigInteger('dibuat_oleh')->nullable();
            $table->unsignedBigInteger('diposting_oleh')->nullable();
            $table->timestamp('diposting_at')->nullable();
            $table->unsignedBigInteger('dibatalkan_oleh')->nullable();
            $table->timestamp('dibatalkan_at')->nullable();
            $table->string('alasan_batal')->nullable();

            $table->timestamps();

            $table->index(['tanggal', 'status']);
            $table->index(['sumber_jenis', 'sumber_id']);
            $table->index('jenis');
        });

        Schema::create('jurnal_baris', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jurnal_id')->constrained('jurnal')->cascadeOnDelete();
            $table->foreignId('akun_id')->constrained('akun')->restrictOnDelete();

            // Melekatkan piutang dan utang pada lawan transaksinya, supaya umur
            // piutang bisa disusun tanpa membuat akun sendiri per pelanggan.
            $table->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();

            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('kredit', 18, 2)->default(0);
            $table->string('keterangan')->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);

            // Ditandai saat baris kas ini cocok dengan rekening koran bank.
            $table->boolean('direkonsiliasi')->default(false);
            $table->date('tanggal_rekonsiliasi')->nullable();

            $table->timestamps();

            // Buku besar selalu dibaca per akun lalu diurut per tanggal; indeks
            // gabungan inilah yang menahan laporan tetap cepat saat jurnal sudah
            // mencapai puluhan ribu baris.
            $table->index(['akun_id', 'jurnal_id']);
            $table->index('kontak_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jurnal_baris');
        Schema::dropIfExists('jurnal');
    }
};
