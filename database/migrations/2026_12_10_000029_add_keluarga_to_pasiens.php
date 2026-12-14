<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data keluarga pasien di pendaftaran: nomor Kartu Keluarga & nama ayah (orang tua). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasiens', function (Blueprint $table) {
            $table->string('no_kk', 16)->nullable()->after('nik');
            $table->string('nama_ayah', 100)->nullable()->after('no_kk');
        });
    }

    public function down(): void
    {
        Schema::table('pasiens', function (Blueprint $table) {
            $table->dropColumn(['no_kk', 'nama_ayah']);
        });
    }
};
