<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Waktu mulai kala I (his teratur): diminta SATUSEHAT (Observation SNOMED 249120008), berbeda dari waktu masuk.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persalinans', function (Blueprint $t) {
            $t->dateTime('kala1_at')->nullable()->after('ketuban_pecah_at');
        });
    }

    public function down(): void
    {
        Schema::table('persalinans', function (Blueprint $t) {
            $t->dropColumn('kala1_at');
        });
    }
};
