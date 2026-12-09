<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kode ICD-9-CM untuk Procedure SATUSEHAT
        Schema::table('tindakans', fn (Blueprint $t) => $t->string('icd9_kode', 10)->nullable()->after('kategori'));
        // Kode KFA (Kamus Farmasi & Alat Kesehatan) untuk Medication SATUSEHAT
        Schema::table('obats', fn (Blueprint $t) => $t->string('kfa_kode', 20)->nullable()->after('kategori'));
    }

    public function down(): void
    {
        Schema::table('obats', fn (Blueprint $t) => $t->dropColumn('kfa_kode'));
        Schema::table('tindakans', fn (Blueprint $t) => $t->dropColumn('icd9_kode'));
    }
};
