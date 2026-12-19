<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekonsiliasi bank.
 *
 * Mencocokkan mutasi yang tercatat di pembukuan dengan yang tercatat di
 * rekening koran. Selisih di antara keduanya hampir selalu berarti salah satu
 * dari dua hal: ada mutasi bank yang belum dicatat di sini — biaya administrasi,
 * bunga, pajak bunga — atau ada catatan di sini yang belum sampai ke bank.
 *
 * Yang pertama adalah temuan; yang kedua wajar dan akan hilang sendiri bulan
 * berikutnya. Tanpa rekonsiliasi, keduanya sama-sama tidak terlihat sampai
 * saldo bukunya jauh berbeda dari saldo bank dan tidak ada yang tahu sejak
 * kapan.
 *
 * Kolom direkonsiliasi dan tanggal_rekonsiliasi pada jurnal_baris digantikan
 * satu tautan ke rekonsiliasinya. Dua kolom yang harus dijaga tetap seiring
 * cepat atau lambat akan berselisih; satu tautan tidak bisa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekonsiliasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('akun_kas_id')->constrained('akun_kas')->restrictOnDelete();

            // Tanggal penutupan rekening koran yang sedang dicocokkan.
            $table->date('tanggal');

            // Saldo akhir menurut rekening koran, diketik dari lembarannya.
            $table->decimal('saldo_koran', 18, 2)->default(0);

            // Saldo menurut buku besar pada tanggal itu, dan selisih yang
            // tersisa sesudah mutasi yang belum masuk bank diperhitungkan.
            // Keduanya disimpan sebagai rekaman: angka pada saat rekonsiliasi
            // dinyatakan selesai, supaya kelak bisa ditelusuri apa adanya.
            $table->decimal('saldo_buku', 18, 2)->default(0);
            $table->decimal('selisih', 18, 2)->default(0);

            $table->string('status', 15)->default('draf');   // draf | selesai
            $table->text('catatan')->nullable();

            $table->unsignedBigInteger('dibuat_oleh')->nullable();
            $table->timestamp('diselesaikan_at')->nullable();
            $table->unsignedBigInteger('diselesaikan_oleh')->nullable();
            $table->timestamps();

            $table->index(['akun_kas_id', 'tanggal']);
        });

        Schema::table('jurnal_baris', function (Blueprint $table) {
            /*
             * Baris yang sudah dicocokkan dengan rekening koran.
             *
             * Menunjuk rekonsiliasinya, bukan sekadar menandai "sudah". Dengan
             * begitu pencocokan bisa dibatalkan seluruhnya dengan menghapus
             * rekonsiliasinya, dan pemeriksa kelak bisa melihat lembar koran
             * mana yang dahulu menjadi dasarnya.
             */
            $table->foreignId('rekonsiliasi_id')->nullable()->after('kontak_id')
                ->constrained('rekonsiliasi')->nullOnDelete();

            $table->dropColumn(['direkonsiliasi', 'tanggal_rekonsiliasi']);
        });
    }

    public function down(): void
    {
        Schema::table('jurnal_baris', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rekonsiliasi_id');
            $table->boolean('direkonsiliasi')->default(false);
            $table->date('tanggal_rekonsiliasi')->nullable();
        });

        Schema::dropIfExists('rekonsiliasi');
    }
};
