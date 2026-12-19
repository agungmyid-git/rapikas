<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan naratif untuk Catatan atas Laporan Keuangan.
 *
 * Tabel ini hanya menyimpan yang ditulis manusia. Rincian pos — kas, piutang,
 * persediaan, aset tetap, utang — tidak disimpan di sini melainkan dihitung
 * dari buku besar setiap kali laporannya dibuka, sebagaimana laporan lain.
 * Menyimpan rinciannya berarti ia bisa berselisih dengan angka di Laporan
 * Posisi Keuangan yang mestinya ia jelaskan.
 *
 * Teks kebijakan akuntansi bawaannya tinggal di CalkService, bukan ditanam ke
 * tabel ini saat usaha dibuat. Dengan begitu usaha yang sudah terlanjur
 * terdaftar ikut mendapat perbaikan kalimatnya, dan yang ingin mengubah
 * kalimatnya cukup menyimpan penggantinya di sini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catatan_calk', function (Blueprint $table) {
            $table->id();

            /*
             * Terisi bila catatan ini mengganti salah satu bagian baku —
             * pernyataan kepatuhan, dasar penyusunan, kebijakan persediaan,
             * dan seterusnya. Kosong berarti catatan tambahan yang ditulis
             * sendiri, misalnya peristiwa setelah tanggal pelaporan.
             */
            $table->string('kunci', 40)->nullable();

            $table->string('judul');
            $table->text('isi');
            $table->unsignedSmallInteger('urutan')->default(0);

            $table->unsignedBigInteger('diubah_oleh')->nullable();
            $table->timestamps();

            $table->unique('kunci');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catatan_calk');
    }
};
