<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sambungan ke Google Drive milik pemilik usaha, untuk salinan data otomatis.
 *
 * Satu baris per usaha. Token penyegaran disimpan terenkripsi (APP_KEY) dan
 * hanya berizin drive.file: RapiKas tidak dapat melihat berkas lain di Drive
 * pemilik, hanya yang dibuatnya sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salinan_drive', function (Blueprint $table) {
            $table->id();
            $table->text('token_penyegar');
            $table->string('email_google')->nullable();
            $table->string('folder_id')->nullable();
            $table->string('frekuensi', 10)->default('mingguan');
            $table->unsignedBigInteger('dihubungkan_oleh')->nullable();
            $table->string('dihubungkan_oleh_nama')->nullable();
            $table->timestamp('terakhir_berhasil_at')->nullable();
            $table->timestamp('terakhir_dicoba_at')->nullable();
            $table->text('galat_terakhir')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salinan_drive');
    }
};
