<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Isian triase yang diminta SATUSEHAT: kategori triase (warna) dan ABCDE bagian E (exposure).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('igd_triases', function (Blueprint $t) {
            $t->string('warna_triase', 10)->nullable()->after('level_saran');
            $t->string('exposure', 500)->nullable()->after('circulation');
        });
    }

    public function down(): void
    {
        Schema::table('igd_triases', function (Blueprint $t) {
            $t->dropColumn(['warna_triase', 'exposure']);
        });
    }
};
