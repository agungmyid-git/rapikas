<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aset tetap, penyusutannya, dan PPh Final UMKM.
 *
 * SAK EMKM paragraf 11.7 mengukur aset tetap pada biaya perolehan dikurangi
 * akumulasi penyusutan, dan paragraf 11.10 menyusutkan dengan metode garis
 * lurus atau saldo menurun. RapiKas memakai garis lurus: ia dapat dijelaskan
 * kepada pemilik usaha dalam satu kalimat, dan menghasilkan beban yang sama
 * tiap bulan sehingga selisih pada laporan bulanan mudah ditelusuri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aset_tetap', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama');
            $table->string('kategori', 40)->nullable();     // Peralatan, Kendaraan, Bangunan
            $table->date('tanggal_perolehan');

            $table->decimal('harga_perolehan', 18, 2);

            // Nilai sisa yang diperkirakan pada akhir umur manfaat. Umumnya nol
            // pada UMKM; kalau diisi, ia tidak ikut disusutkan.
            $table->decimal('nilai_residu', 18, 2)->default(0);

            // Umur manfaat dalam bulan. Bulan, bukan tahun, supaya aset yang
            // dibeli pada pertengahan tahun tersusut sejak bulan berikutnya.
            $table->unsignedSmallInteger('umur_bulan');

            $table->string('metode', 20)->default('garis_lurus');

            $table->foreignId('akun_aset_id')->constrained('akun')->restrictOnDelete();
            $table->foreignId('akun_akumulasi_id')->constrained('akun')->restrictOnDelete();
            $table->foreignId('akun_beban_id')->constrained('akun')->restrictOnDelete();

            // Cerminan jumlah baris penyusutan; acuannya tetap tabel penyusutan.
            $table->decimal('akumulasi', 18, 2)->default(0);

            // aktif | dilepas | dihentikan
            $table->string('status', 15)->default('aktif');
            $table->date('tanggal_pelepasan')->nullable();
            $table->decimal('nilai_pelepasan', 18, 2)->nullable();
            $table->string('keterangan')->nullable();

            $table->unsignedBigInteger('dibuat_oleh')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('penyusutan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aset_id')->constrained('aset_tetap')->cascadeOnDelete();
            $table->foreignId('periode_id')->constrained('periode')->restrictOnDelete();
            $table->date('tanggal');
            $table->decimal('jumlah', 18, 2);
            $table->decimal('akumulasi_setelah', 18, 2);
            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal')->nullOnDelete();
            $table->timestamps();

            // Satu aset hanya boleh disusutkan sekali per periode. Tanpa batas
            // ini, menjalankan perintah penyusutan dua kali dalam satu bulan
            // akan menggandakan bebannya tanpa jejak yang jelas.
            $table->unique(['aset_id', 'periode_id']);
        });

        /*
         * PPh Final UMKM.
         *
         * PP 55/2022 Pasal 57 mengenakan 0,5% dari peredaran bruto setiap bulan,
         * bersifat final, disetor paling lambat tanggal 15 bulan berikutnya.
         * Bagi wajib pajak orang pribadi, Pasal 60 ayat (2) membebaskan
         * peredaran bruto sampai Rp500 juta dalam satu tahun pajak — karena itu
         * omzet kumulatif setahun ikut disimpan, sebab pembebasan itu berlaku
         * atas akumulasi, bukan atas omzet bulan berjalan.
         */
        Schema::create('pajak_final', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periode_id')->constrained('periode')->restrictOnDelete();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan');

            $table->decimal('omzet_bruto', 18, 2)->default(0);
            $table->decimal('omzet_kumulatif', 18, 2)->default(0);

            // Bagian omzet yang dibebaskan pada bulan ini karena akumulasi
            // setahun belum melewati batas Pasal 60 ayat (2).
            $table->decimal('omzet_dibebaskan', 18, 2)->default(0);

            $table->decimal('dasar_pengenaan', 18, 2)->default(0);
            $table->decimal('tarif', 5, 2)->default(0.5);
            $table->decimal('jumlah', 18, 2)->default(0);

            // dihitung | disetor
            $table->string('status', 15)->default('dihitung');
            $table->date('tanggal_setor')->nullable();
            $table->string('ntpn', 40)->nullable();          // dari bukti penerimaan negara
            $table->string('keterangan')->nullable();

            $table->foreignId('jurnal_id')->nullable()->constrained('jurnal')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tahun', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pajak_final');
        Schema::dropIfExists('penyusutan');
        Schema::dropIfExists('aset_tetap');
    }
};
