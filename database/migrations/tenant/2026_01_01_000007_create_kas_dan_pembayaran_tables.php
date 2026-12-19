<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uang masuk dan uang keluar.
 *
 * Dua tabel dengan tugas berbeda, dan bedanya penting:
 *
 *   pembayaran      pelunasan faktur penjualan atau tagihan pembelian.
 *                   Mengurangi piutang atau utang, bukan menambah pendapatan.
 *
 *   transaksi_kas   uang masuk-keluar yang bukan pelunasan faktur: membayar
 *                   listrik, setor modal, ambil prive, pindah uang dari laci
 *                   ke bank.
 *
 * Memisahkan keduanya mencegah kesalahan yang paling sering terjadi pada
 * pembukuan UMKM: pelunasan piutang dicatat lagi sebagai pendapatan, sehingga
 * satu penjualan terhitung dua kali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembayaran', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->date('tanggal');

            // masuk  : pelanggan melunasi faktur penjualan
            // keluar : kita melunasi tagihan pemasok
            $table->string('arah', 10);

            $table->foreignId('kontak_id')->nullable()->constrained('kontak')->restrictOnDelete();
            $table->foreignId('akun_kas_id')->constrained('akun_kas')->restrictOnDelete();

            $table->decimal('jumlah', 18, 2);
            $table->string('metode', 20)->default('tunai');   // tunai | transfer | qris | kartu
            $table->string('referensi', 60)->nullable();
            $table->string('keterangan')->nullable();

            $table->string('status', 15)->default('draf');    // draf | diposting | dibatalkan
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal')->nullOnDelete();

            $table->unsignedBigInteger('dibuat_oleh')->nullable();
            $table->timestamp('diposting_at')->nullable();
            $table->string('alasan_batal')->nullable();
            $table->timestamps();

            $table->index(['tanggal', 'arah']);
            $table->index('kontak_id');
        });

        /*
         * Ke faktur mana sebuah pembayaran dialokasikan.
         *
         * Satu setoran sering melunasi beberapa faktur sekaligus, dan satu
         * faktur besar sering dicicil beberapa kali. Karena itu hubungannya
         * banyak-ke-banyak, bukan kolom pembayaran_id di tabel faktur.
         */
        Schema::create('pembayaran_alokasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pembayaran_id')->constrained('pembayaran')->cascadeOnDelete();
            $table->foreignId('penjualan_id')->nullable()->constrained('penjualan')->cascadeOnDelete();
            $table->foreignId('pembelian_id')->nullable()->constrained('pembelian')->cascadeOnDelete();
            $table->decimal('jumlah', 18, 2);
            $table->timestamps();

            $table->index('penjualan_id');
            $table->index('pembelian_id');
        });

        Schema::create('transaksi_kas', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->date('tanggal');

            // masuk | keluar | transfer
            $table->string('jenis', 10);

            $table->foreignId('akun_kas_id')->constrained('akun_kas')->restrictOnDelete();

            // Hanya untuk transfer antar tempat uang.
            $table->foreignId('akun_kas_tujuan_id')->nullable()->constrained('akun_kas')->nullOnDelete();

            // Akun lawan: beban listrik, modal pemilik, prive, dan sebagainya.
            // Kosong untuk transfer, karena kedua sisinya sudah berupa kas.
            $table->foreignId('akun_lawan_id')->nullable()->constrained('akun')->restrictOnDelete();

            $table->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();

            $table->decimal('jumlah', 18, 2);
            $table->string('metode', 20)->default('tunai');
            $table->string('referensi', 60)->nullable();
            $table->string('keterangan');

            $table->string('status', 15)->default('draf');
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal')->nullOnDelete();

            $table->unsignedBigInteger('dibuat_oleh')->nullable();
            $table->timestamp('diposting_at')->nullable();
            $table->string('alasan_batal')->nullable();
            $table->timestamps();

            $table->index(['tanggal', 'jenis']);
            $table->index('akun_kas_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaksi_kas');
        Schema::dropIfExists('pembayaran_alokasi');
        Schema::dropIfExists('pembayaran');
    }
};
