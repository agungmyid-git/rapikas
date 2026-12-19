<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun pengguna hidup di basis data pusat, bukan di basis data usaha.
 *
 * Alasannya praktis: di Indonesia satu orang sering memegang pembukuan
 * beberapa UMKM sekaligus — pemilik yang punya dua toko, atau jasa pembukuan
 * yang melayani belasan klien. Kalau akun disimpan di dalam basis data tiap
 * usaha, orang itu harus punya kata sandi berbeda untuk tiap pembukuan.
 *
 * Yang menentukan usaha mana yang boleh dibuka adalah tabel usaha_pengguna.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('telepon', 25)->nullable();
            $table->string('foto')->nullable();

            // Pengelola portal RapiKas, bukan pengguna UMKM. Boleh melihat
            // daftar usaha dan menyediakan basis data baru.
            $table->boolean('super_admin')->default(false);

            $table->boolean('aktif')->default(true);
            $table->timestamp('terakhir_masuk_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
