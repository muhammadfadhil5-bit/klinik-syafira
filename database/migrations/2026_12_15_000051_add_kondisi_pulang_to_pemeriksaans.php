<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Kondisi saat meninggalkan rumah sakit: Stabil, Tidak stabil, Perbaikan (Playbook Resume Medis RJ bab 26, Condition SNOMED CT).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pemeriksaans', function (Blueprint $t) {
            $t->string('kondisi_pulang', 15)->nullable()->after('tindak_lanjut');
        });
    }

    public function down(): void
    {
        Schema::table('pemeriksaans', function (Blueprint $t) {
            $t->dropColumn('kondisi_pulang');
        });
    }
};
