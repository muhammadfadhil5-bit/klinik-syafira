<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nama kepala keluarga pasien di pendaftaran (menggantikan isian no. KK & nama ayah di form). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasiens', function (Blueprint $table) {
            $table->string('nama_kepala_keluarga', 100)->nullable()->after('nik');
        });
    }

    public function down(): void
    {
        Schema::table('pasiens', function (Blueprint $table) {
            $table->dropColumn('nama_kepala_keluarga');
        });
    }
};
