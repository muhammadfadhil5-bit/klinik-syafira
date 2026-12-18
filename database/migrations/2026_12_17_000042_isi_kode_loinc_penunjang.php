<?php

use Database\Seeders\PenunjangSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Isi kode LOINC & spesimen untuk pemeriksaan lab/radiologi bawaan (berdasarkan kode tindakan & nama parameter).
 * Hanya kolom yang masih kosong yang diisi, jadi isian manual di master tidak ditimpa.
 */
return new class extends Migration
{
    public function up(): void
    {
        PenunjangSeeder::isiKodeLoinc();
    }

    public function down(): void
    {
        //
    }
};
