<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ID SATUSEHAT pasien/nakes tidak selalu berupa IHS Number pendek: sebagian Practitioner/Patient memakai id UUID (36 karakter).
 * Kolom 20 karakter membuat penyimpanan gagal (galat 500 tanpa pesan), jadi diperpanjang seperti kolom id SATUSEHAT lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['pasiens', 'dokters'] as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->string('ihs_number', 64)->nullable()->change());
        }
    }

    public function down(): void
    {
        foreach (['pasiens', 'dokters'] as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->string('ihs_number', 20)->nullable()->change());
        }
    }
};
