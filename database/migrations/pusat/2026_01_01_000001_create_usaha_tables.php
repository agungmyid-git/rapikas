<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar UMKM yang terdaftar di portal, beserta siapa yang boleh membukanya.
 *
 * Tabel ini tidak memuat satu angka pembukuan pun. Ia hanya menunjuk ke mana
 * pembukuan sebuah usaha disimpan, lewat kolom "basis_data".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usaha', function (Blueprint $table) {
            $table->id();

            // Identitas usaha
            $table->string('nama');                              // "Warung Buah Segar"
            $table->string('slug', 60)->unique();                // "warung-buah-segar"
            $table->string('nama_pemilik');
            $table->string('bidang')->nullable();                // "Toko kelontong"

            // Menentukan modul mana yang masuk akal ditampilkan. Usaha jasa
            // tidak perlu persediaan; usaha dagang wajib punya.
            $table->string('jenis_usaha', 20)->default('dagang'); // dagang | jasa | manufaktur | campuran

            // Skala menurut UU 20/2008 Pasal 6 — dipakai untuk pengingat,
            // bukan untuk membatasi apa pun.
            $table->string('skala', 15)->default('mikro');        // mikro | kecil | menengah

            /*
             * Bentuk badan usaha. Bukan sekadar keterangan: pembebasan PPh atas
             * peredaran bruto Rp500 juta setahun (PP 55/2022 Pasal 60 ayat 2)
             * hanya berlaku bagi wajib pajak orang pribadi. CV, PT, dan koperasi
             * dikenai 0,5% sejak rupiah pertama, sehingga menebaknya dari data
             * lain akan menghasilkan pajak yang salah hitung.
             */
            $table->string('bentuk_badan', 20)->default('orang_pribadi'); // orang_pribadi | cv | pt | firma | koperasi

            // Legalitas
            $table->string('npwp', 25)->nullable();
            $table->string('nib', 30)->nullable();

            // Alamat & kontak
            $table->string('alamat')->nullable();
            $table->string('kota', 60)->nullable();
            $table->string('provinsi', 60)->nullable();
            $table->string('kode_pos', 10)->nullable();
            $table->string('telepon', 25)->nullable();
            $table->string('email')->nullable();
            $table->string('logo')->nullable();

            /*
             * Perpajakan.
             *
             * Sebagian besar UMKM memakai PPh Final 0,5% dari peredaran bruto
             * (PP 55/2022 Pasal 57). Wajib pajak orang pribadi baru dikenai
             * setelah omzet setahun melewati Rp500 juta (Pasal 60 ayat 2), dan
             * fasilitas ini ada batas waktunya menurut bentuk usahanya.
             *
             * PPN baru dipungut kalau usaha sudah dikukuhkan sebagai PKP.
             */
            $table->string('skema_pajak', 20)->default('pph_final'); // pph_final | pph_normal
            $table->decimal('tarif_pph_final', 5, 2)->default(0.5);
            $table->boolean('pkp')->default(false);
            $table->decimal('tarif_ppn', 5, 2)->default(11);
            $table->date('pkp_sejak')->nullable();

            /*
             * Letak pembukuannya. Satu usaha satu basis data — tidak ada
             * kolom pemisah di dalam tabel pembukuan, karena tabelnya memang
             * tidak pernah bertemu.
             */
            $table->string('basis_data', 64)->unique();

            // Kalau suatu saat sebuah usaha dipindah ke server basis data
            // sendiri, cukup isi kolom ini; kosong berarti server bawaan.
            $table->string('db_host')->nullable();
            $table->unsignedSmallInteger('db_port')->nullable();

            // aktif | ditangguhkan | nonaktif
            // ditangguhkan: masih boleh dibaca, tidak boleh menulis.
            $table->string('status', 15)->default('aktif');
            $table->string('paket', 15)->default('gratis');
            $table->date('berlaku_sampai')->nullable();

            $table->timestamp('disiapkan_at')->nullable();   // basis data selesai dibuat
            $table->foreignId('didaftarkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        /*
         * Siapa boleh membuka usaha yang mana, dan sebagai apa.
         *
         * Peran melekat pada pasangan orang–usaha, bukan pada orangnya. Satu
         * akuntan bisa jadi "akuntan" di usaha A dan hanya "pelihat" di B.
         */
        Schema::create('usaha_pengguna', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usaha_id')->constrained('usaha')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // pemilik  akses penuh, termasuk menghapus usaha
            // admin    akses penuh kecuali menghapus usaha
            // akuntan  memasukkan dan memposting transaksi
            // kasir    hanya transaksi kas, penjualan, dan pembelian harian
            // pelihat  hanya membaca laporan
            $table->string('peran', 15)->default('pelihat');

            $table->boolean('aktif')->default(true);
            $table->timestamp('terakhir_dibuka_at')->nullable();
            $table->timestamps();

            $table->unique(['usaha_id', 'user_id']);
        });

        // Jejak penyediaan dan perubahan usaha di tingkat portal.
        Schema::create('log_pusat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usaha_id')->nullable()->constrained('usaha')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('aksi', 40);
            $table->string('keterangan');
            $table->json('data')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['usaha_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_pusat');
        Schema::dropIfExists('usaha_pengguna');
        Schema::dropIfExists('usaha');
    }
};
