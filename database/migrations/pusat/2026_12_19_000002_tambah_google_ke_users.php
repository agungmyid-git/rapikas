<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tautan akun Google untuk "Masuk dengan Google".
 *
 * Yang dicocokkan saat masuk adalah google_sub — pengenal tetap akun Google
 * yang tidak berubah walau alamat Gmail-nya diganti — bukan alamat surel.
 * Mencocokkan lewat surel akan membuka akun siapa pun yang alamat surelnya
 * kebetulan sama dengan akun Google orang lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('google_sub', 255)->nullable()->unique()->after('password');
            $t->string('google_email', 180)->nullable()->after('google_sub');
            $t->timestamp('google_ditautkan_at')->nullable()->after('google_email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['google_sub']);
            $t->dropColumn(['google_sub', 'google_email', 'google_ditautkan_at']);
        });
    }
};
