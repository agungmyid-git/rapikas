<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retur penjualan dan retur pembelian.
 *
 * Retur selalu merujuk faktur asalnya, tidak pernah berdiri sendiri. Dua sebab,
 * dan keduanya menentukan kebenaran angkanya:
 *
 *   1. Harga pokok barang yang kembali harus memakai harga pokok saat barang
 *      itu dijual, bukan rata-rata yang berlaku sekarang. Rata-rata sudah
 *      bergeser oleh pembelian sesudahnya, dan memakai angka baru membuat laba
 *      penjualan lama ikut berubah.
 *
 *   2. Tanpa rujukan, tidak ada cara mencegah barang diretur lebih banyak
 *      daripada yang pernah dijual.
 *
 * Nilai yang diretur tidak mengurangi kolom total pada faktur — faktur adalah
 * catatan tentang apa yang dahulu terjadi dan tidak ditulis ulang. Yang
 * berkurang adalah sisa tagihannya, lewat kolom "diretur".
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * Nilai retur yang memotong tagihan.
         *
         * Hanya retur bercara "potong_tagihan" yang masuk sini. Retur yang
         * uangnya benar-benar dikembalikan tidak mengubah sisa tagihan — yang
         * berpindah adalah kasnya, dan itu sudah tercatat di jurnalnya.
         *
         * Seperti kolom terbayar, angka ini dihitung ulang dari barisnya oleh
         * service dan tidak pernah ditambah atau dikurangi bertahap: satu
         * pembatalan yang meleset akan menyisakan angka yang tidak bisa
         * ditelusuri lagi.
         */
        Schema::table('penjualan', function (Blueprint $table) {
            $table->decimal('diretur', 18, 2)->default(0)->after('terbayar');
        });

        Schema::table('pembelian', function (Blueprint $table) {
            $table->decimal('diretur', 18, 2)->default(0)->after('terbayar');
        });

        foreach (['penjualan', 'pembelian'] as $asal) {
            Schema::create("retur_{$asal}", function (Blueprint $table) use ($asal) {
                $table->id();
                $table->string('nomor', 30)->unique();
                $table->date('tanggal');

                $table->foreignId("{$asal}_id")->constrained($asal)->restrictOnDelete();
                $table->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();

                /*
                 * potong_tagihan : sisa utang atau piutangnya yang berkurang
                 * uang_kembali   : uangnya benar-benar berpindah
                 *
                 * Faktur tunai yang sudah lunas hanya bisa "uang_kembali":
                 * tidak ada lagi tagihan yang bisa dipotong.
                 */
                $table->string('cara_kembali', 20)->default('potong_tagihan');
                $table->foreignId('akun_kas_id')->nullable()->constrained('akun_kas')->nullOnDelete();

                $table->string('alasan');
                $table->decimal('subtotal', 18, 2)->default(0);
                $table->decimal('ppn', 18, 2)->default(0);
                $table->decimal('total', 18, 2)->default(0);

                // Hanya terisi pada retur penjualan: harga pokok barang yang
                // masuk kembali ke gudang.
                $table->decimal('total_hpp', 18, 2)->default(0);

                $table->string('status', 15)->default('diposting');   // diposting | dibatalkan
                $table->foreignId('jurnal_id')->nullable()->constrained('jurnal')->nullOnDelete();

                $table->unsignedBigInteger('dibuat_oleh')->nullable();
                $table->timestamp('diposting_at')->nullable();
                $table->string('alasan_batal')->nullable();
                $table->timestamps();

                $table->index(['tanggal', 'status']);
                $table->index("{$asal}_id");
            });

            Schema::create("retur_{$asal}_baris", function (Blueprint $table) use ($asal) {
                $table->id();
                $table->foreignId("retur_{$asal}_id")->constrained("retur_{$asal}")->cascadeOnDelete();

                // Baris faktur asalnya. Dari sini harga, harga pokok, dan batas
                // kuantitas yang boleh diretur diambil.
                $table->foreignId("{$asal}_baris_id")->constrained("{$asal}_baris")->restrictOnDelete();

                $table->foreignId('barang_id')->nullable()->constrained('barang')->restrictOnDelete();
                $table->foreignId('akun_id')->nullable()->constrained('akun')->nullOnDelete();

                $table->string('deskripsi');
                $table->decimal('qty', 18, 4);
                $table->string('satuan', 20)->nullable();
                $table->decimal('harga', 18, 2)->default(0);
                $table->decimal('jumlah', 18, 2)->default(0);

                $table->decimal('hpp_satuan', 18, 4)->default(0);
                $table->decimal('hpp_total', 18, 2)->default(0);

                $table->unsignedSmallInteger('urutan')->default(0);
                $table->timestamps();

                $table->index("{$asal}_baris_id");
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('retur_pembelian_baris');
        Schema::dropIfExists('retur_pembelian');
        Schema::dropIfExists('retur_penjualan_baris');
        Schema::dropIfExists('retur_penjualan');

        Schema::table('pembelian', fn (Blueprint $table) => $table->dropColumn('diretur'));
        Schema::table('penjualan', fn (Blueprint $table) => $table->dropColumn('diretur'));
    }
};
