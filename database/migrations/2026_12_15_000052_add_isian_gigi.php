<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec SATUSEHAT Tahap 1, B1 (Playbook Gigi bab 3, 4, 11): rhesus di data pasien (dekat golongan darah);
// status kehamilan, indeks OHIS, dan prognosis di odontogram. Hanya menambah kolom (nullable).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasiens', function (Blueprint $table) {
            $table->string('rhesus', 1)->nullable()->after('golongan_darah');
        });
        Schema::table('odontograms', function (Blueprint $table) {
            $table->json('klinis')->nullable()->after('mulut');
        });
    }

    public function down(): void
    {
        Schema::table('odontograms', fn (Blueprint $table) => $table->dropColumn('klinis'));
        Schema::table('pasiens', fn (Blueprint $table) => $table->dropColumn('rhesus'));
    }
};
