<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bagan akun menurut SAK EMKM.
 *
 * SAK EMKM (berlaku sejak 1 Januari 2018) menuntut tiga laporan: Laporan Posisi
 * Keuangan, Laporan Laba Rugi, dan Catatan atas Laporan Keuangan. Ketiganya
 * dapat disusun dari kolom-kolom di bawah tanpa perlu tabel pemetaan terpisah:
 *
 *   kelompok      menentukan laporan mana yang memuat akun ini
 *   sub_kelompok  menentukan di bawah subjudul mana ia dicetak
 *   saldo_normal  menentukan tanda saldonya
 *
 * Berbeda dari SAP yang memaksa dua buku sekaligus (akrual dan kas), SAK EMKM
 * hanya satu basis — akrual sederhana. Karena itu jurnal di sini cukup seimbang
 * satu kali: debit = kredit, titik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('akun', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();               // "1-1101"
            $table->string('nama');
            $table->foreignId('induk_id')->nullable()->constrained('akun')->nullOnDelete();
            $table->unsignedTinyInteger('level')->default(1);

            /*
             * aset | kewajiban | ekuitas            -> Laporan Posisi Keuangan
             * pendapatan | beban_pokok | beban      -> Laporan Laba Rugi
             * pendapatan_lain | beban_lain | pajak  -> Laporan Laba Rugi (bawah)
             */
            $table->string('kelompok', 20);

            /*
             * aset_lancar | aset_tetap
             * kewajiban_pendek | kewajiban_panjang
             * ekuitas
             * dan untuk laba rugi: penjualan | hpp | operasional | lain | pajak
             */
            $table->string('sub_kelompok', 25)->nullable();

            $table->char('saldo_normal', 1);                    // D | K

            /*
             * Hanya akun detail yang boleh menerima jurnal. Akun induk ada
             * untuk menjumlahkan, bukan untuk ditransaksikan — kalau ia boleh
             * menerima angka, jumlah induk tidak lagi sama dengan jumlah
             * anak-anaknya dan neraca berhenti bisa ditelusuri.
             */
            $table->boolean('detail')->default(true);

            /*
             * Akun lawan: Akumulasi Penyusutan, Retur Penjualan, Potongan
             * Penjualan. Disajikan sebagai pengurang di laporan meski saldo
             * normalnya berlawanan dengan kelompoknya.
             */
            $table->boolean('kontra')->default(false);

            /*
             * Akun bawaan yang ditunjuk oleh modul lain lewat pengaturan.
             * Tidak boleh dihapus, sebab menghapusnya membuat penerbitan
             * faktur atau pencatatan penyusutan gagal di tengah jalan.
             */
            $table->boolean('sistem')->default(false);

            $table->boolean('aktif')->default(true);
            $table->string('keterangan')->nullable();

            // Bahasa sehari-hari untuk pemilik warung yang tidak kenal istilah
            // akuntansi. Ditampilkan sebagai penjelasan di formulir.
            $table->string('nama_awam')->nullable();

            $table->timestamps();

            $table->index(['kelompok', 'kode']);
            $table->index('induk_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('akun');
    }
};
