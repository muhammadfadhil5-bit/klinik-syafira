<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Diagnosa masuk berkode ICD-10 untuk admisi dari kunjungan poli yang belum selesai diperiksa. Playbook Rawat Jalan dan Rawat Inap bab 2
// mewajibkan Encounter.diagnosis, dan server SATUSEHAT menolak Encounter finished tanpa diagnosis.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rawat_inaps', function (Blueprint $t) {
            $t->unsignedBigInteger('icd10_masuk_id')->nullable()->after('diagnosa_masuk');
        });
    }

    public function down(): void
    {
        Schema::table('rawat_inaps', function (Blueprint $t) {
            $t->dropColumn('icd10_masuk_id');
        });
    }
};
