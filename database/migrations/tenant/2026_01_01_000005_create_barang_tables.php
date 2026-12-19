<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barang dagangan dan kartu stoknya.
 *
 * SAK EMKM paragraf 9.2 mengukur persediaan pada biaya perolehan, dan
 * membolehkan biaya itu ditentukan dengan rumus masuk-pertama-keluar-pertama
 * (FIFO) atau rata-rata tertimbang. RapiKas memakai rata-rata bergerak sebagai
 * bawaan karena ia bisa dihitung sekali jalan pada saat transaksi terjadi,
 * sehingga harga pokok penjualan langsung diketahui saat nota dicetak.
 *
 * Berbeda dari saldo akun yang selalu dihitung ulang dari jurnal, saldo stok
 * memang disimpan. Rata-rata bergerak bersifat berurutan: harga pokok satu
 * penjualan bergantung pada saldo tepat sebelum penjualan itu, sehingga
 * angkanya harus tersimpan di barisnya sendiri. Yang menjadi acuan adalah
 * kartu_stok; kolom stok dan hpp pada tabel barang hanyalah salinan baris
 * terakhir, dan bisa disusun ulang kapan saja dengan rapikas:hitung-ulang-stok.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori_barang', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('keterangan')->nullable();
            $table->timestamps();

            $table->unique('nama');
        });

        Schema::create('barang', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('barcode', 40)->nullable();
            $table->string('nama');
            $table->foreignId('kategori_id')->nullable()->constrained('kategori_barang')->nullOnDelete();

            // barang: punya stok dan harga pokok
            // jasa  : tidak ada stok, penjualannya langsung jadi pendapatan
            $table->string('jenis', 10)->default('barang');
            $table->string('satuan', 20)->default('pcs');

            $table->decimal('harga_jual', 18, 2)->default(0);
            $table->decimal('harga_beli_terakhir', 18, 2)->default(0);

            /*
             * Cerminan baris terakhir kartu stok. Empat angka di belakang koma
             * karena UMKM menjual dalam pecahan satuan — setengah kilo cabai,
             * seperempat meter kain.
             */
            $table->decimal('stok', 18, 4)->default(0);
            $table->decimal('hpp_rata2', 18, 4)->default(0);
            $table->decimal('nilai_persediaan', 18, 2)->default(0);

            $table->decimal('stok_minimum', 18, 4)->default(0);

            // Akun yang dipakai saat barang ini dijual atau dibeli. Kosong
            // berarti memakai akun bawaan dari pengaturan.
            $table->foreignId('akun_persediaan_id')->nullable()->constrained('akun')->nullOnDelete();
            $table->foreignId('akun_penjualan_id')->nullable()->constrained('akun')->nullOnDelete();
            $table->foreignId('akun_hpp_id')->nullable()->constrained('akun')->nullOnDelete();

            $table->boolean('kena_ppn')->default(true);
            $table->boolean('aktif')->default(true);
            $table->string('gambar')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->index(['jenis', 'aktif']);
            $table->index('nama');
        });

        Schema::create('kartu_stok', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barang_id')->constrained('barang')->cascadeOnDelete();
            $table->date('tanggal');

            // saldo_awal | pembelian | penjualan | retur_jual | retur_beli |
            // penyesuaian | pemakaian
            $table->string('jenis', 20);

            $table->string('sumber_jenis', 40)->nullable();
            $table->unsignedBigInteger('sumber_id')->nullable();
            $table->string('keterangan')->nullable();

            $table->decimal('qty_masuk', 18, 4)->default(0);
            $table->decimal('qty_keluar', 18, 4)->default(0);
            $table->decimal('harga_satuan', 18, 4)->default(0);
            $table->decimal('nilai_masuk', 18, 2)->default(0);
            $table->decimal('nilai_keluar', 18, 2)->default(0);

            // Keadaan sesudah baris ini. Inilah yang membuat kartu stok bisa
            // dibaca sebagai riwayat, bukan sekadar tumpukan mutasi.
            $table->decimal('saldo_qty', 18, 4)->default(0);
            $table->decimal('saldo_nilai', 18, 2)->default(0);
            $table->decimal('hpp_rata2', 18, 4)->default(0);

            $table->timestamps();

            // Urutan baca kartu stok: per barang, per tanggal, lalu per urutan
            // pemasukan. Dua transaksi pada hari yang sama harus punya urutan
            // yang pasti, sebab rata-rata bergerak berubah menurut urutannya.
            $table->index(['barang_id', 'tanggal', 'id']);
            $table->index(['sumber_jenis', 'sumber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kartu_stok');
        Schema::dropIfExists('barang');
        Schema::dropIfExists('kategori_barang');
    }
};
