<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Nama resmi ICD-10 versi 2010 menurut SATUSEHAT ("ICD-10 Code Description", Playbook Resume Medis RJ bab 13).
// `nama` tetap nama yang tampil di layar (boleh Bahasa Indonesia); `nama_resmi` yang dikirim ke SATUSEHAT.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('icd10s', function (Blueprint $t) {
            $t->string('nama_resmi', 255)->nullable()->after('nama');
        });
    }

    public function down(): void
    {
        Schema::table('icd10s', function (Blueprint $t) {
            $t->dropColumn('nama_resmi');
        });
    }
};
