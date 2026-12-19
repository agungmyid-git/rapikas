<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lawan transaksi (pelanggan dan pemasok) serta tempat uang disimpan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kontak', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->nullable();
            $table->string('nama');

            // pelanggan | pemasok | keduanya | karyawan | lainnya
            // Banyak UMKM berbelanja dan menjual kepada orang yang sama; karena
            // itu "keduanya" disediakan, bukan memaksa dua baris terpisah.
            $table->string('jenis', 15)->default('pelanggan');

            $table->string('nama_kontak')->nullable();
            $table->string('telepon', 25)->nullable();
            $table->string('email')->nullable();
            $table->string('npwp', 25)->nullable();
            $table->string('alamat')->nullable();
            $table->string('kota', 60)->nullable();

            // Batas piutang dan tempo bawaan, dipakai sebagai peringatan saat
            // faktur baru dibuat. Nol berarti tanpa batas.
            $table->decimal('batas_piutang', 18, 2)->default(0);
            $table->unsignedSmallInteger('tempo_hari')->default(0);

            $table->boolean('aktif')->default(true);
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->unique('kode');
            $table->index(['jenis', 'nama']);
        });

        /*
         * Tempat uang: laci kasir, rekening bank, dompet digital.
         *
         * Tiap tempat menunjuk satu akun di bagan akun. Saldonya tidak disimpan
         * di sini — ia selalu dihitung dari buku besar akun itu. Menyimpan saldo
         * di dua tempat berarti cepat atau lambat keduanya berbeda, dan tidak
         * ada cara memutuskan mana yang benar.
         */
        Schema::create('akun_kas', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('jenis', 15)->default('kas');        // kas | bank | ewallet
            $table->foreignId('akun_id')->constrained('akun')->restrictOnDelete();
            $table->string('bank', 60)->nullable();
            $table->string('no_rekening', 40)->nullable();
            $table->string('atas_nama')->nullable();
            $table->boolean('utama')->default(false);           // dipilih lebih dulu di formulir
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            // Satu akun buku besar hanya boleh mewakili satu tempat uang. Kalau
            // dua kas menunjuk akun yang sama, mutasi keduanya tercampur dan
            // rekonsiliasi bank tidak lagi mungkin dikerjakan.
            $table->unique('akun_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('akun_kas');
        Schema::dropIfExists('kontak');
    }
};
