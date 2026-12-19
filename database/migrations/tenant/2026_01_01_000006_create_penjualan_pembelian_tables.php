<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penjualan dan pembelian.
 *
 * Keduanya sengaja dibuat sebangun: kolom yang sama, alur status yang sama,
 * hanya berbeda arah. Yang membedakan cuma akun lawan yang dipakai saat
 * jurnalnya dibentuk — piutang lawan pendapatan, atau persediaan lawan utang.
 *
 * Nilai terbayar disimpan supaya daftar piutang tidak perlu menjumlahkan
 * seluruh alokasi pembayaran setiap kali dibuka. Ia diperbarui hanya oleh
 * PembayaranService, dan bisa dihitung ulang dari pembayaran_alokasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['penjualan' => 'pelanggan', 'pembelian' => 'pemasok'] as $tabel => $lawan) {
            Schema::create($tabel, function (Blueprint $table) {
                $table->id();
                $table->string('nomor', 30)->unique();
                $table->date('tanggal');
                $table->date('jatuh_tempo')->nullable();

                $table->foreignId('kontak_id')->nullable()->constrained('kontak')->restrictOnDelete();

                // tunai  : uang berpindah saat itu juga, tanpa piutang/utang
                // kredit : menimbulkan piutang atau utang sampai dibayar
                $table->string('cara_bayar', 10)->default('tunai');

                // Diisi hanya untuk transaksi tunai.
                $table->foreignId('akun_kas_id')->nullable()->constrained('akun_kas')->nullOnDelete();

                $table->string('referensi', 60)->nullable();   // nomor nota pemasok
                $table->string('keterangan')->nullable();

                $table->decimal('subtotal', 18, 2)->default(0);
                $table->decimal('diskon', 18, 2)->default(0);
                $table->decimal('biaya_kirim', 18, 2)->default(0);

                // Dasar Pengenaan Pajak dan PPN. Nol untuk usaha yang belum
                // dikukuhkan sebagai Pengusaha Kena Pajak.
                $table->decimal('dpp', 18, 2)->default(0);
                $table->decimal('ppn', 18, 2)->default(0);

                $table->decimal('total', 18, 2)->default(0);
                $table->decimal('terbayar', 18, 2)->default(0);

                // Total harga pokok barang yang keluar. Disimpan sebagai
                // rekaman: harga pokok hari itu tidak boleh berubah kalau
                // rata-rata bergerak bergeser oleh pembelian sesudahnya.
                $table->decimal('total_hpp', 18, 2)->default(0);

                // draf | diposting | dibatalkan
                // Lunas atau belum ditentukan dari terbayar, bukan dari status,
                // supaya keduanya tidak bisa saling bertentangan.
                $table->string('status', 15)->default('draf');

                $table->foreignId('jurnal_id')->nullable()->constrained('jurnal')->nullOnDelete();

                $table->unsignedBigInteger('dibuat_oleh')->nullable();
                $table->unsignedBigInteger('diposting_oleh')->nullable();
                $table->timestamp('diposting_at')->nullable();
                $table->string('alasan_batal')->nullable();
                $table->timestamps();

                $table->index(['tanggal', 'status']);
                $table->index(['kontak_id', 'status']);
                $table->index('jatuh_tempo');
            });

            Schema::create($tabel.'_baris', function (Blueprint $table) use ($tabel) {
                $table->id();
                $table->foreignId($tabel.'_id')->constrained($tabel)->cascadeOnDelete();

                // Kosong berarti baris bebas — jasa, ongkos, atau barang yang
                // tidak dicatat stoknya. Untuk baris seperti itu akun_id wajib.
                $table->foreignId('barang_id')->nullable()->constrained('barang')->restrictOnDelete();
                $table->foreignId('akun_id')->nullable()->constrained('akun')->nullOnDelete();

                $table->string('deskripsi');
                $table->decimal('qty', 18, 4)->default(1);
                $table->string('satuan', 20)->nullable();
                $table->decimal('harga', 18, 2)->default(0);
                $table->decimal('diskon_persen', 5, 2)->default(0);
                $table->decimal('diskon_nilai', 18, 2)->default(0);
                $table->decimal('jumlah', 18, 2)->default(0);

                // Harga pokok satuan pada saat barang keluar. Hanya terisi di
                // penjualan, dan hanya untuk barang yang stoknya dicatat.
                $table->decimal('hpp_satuan', 18, 4)->default(0);
                $table->decimal('hpp_total', 18, 2)->default(0);

                $table->unsignedSmallInteger('urutan')->default(0);
                $table->timestamps();

                $table->index('barang_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pembelian_baris');
        Schema::dropIfExists('pembelian');
        Schema::dropIfExists('penjualan_baris');
        Schema::dropIfExists('penjualan');
    }
};
