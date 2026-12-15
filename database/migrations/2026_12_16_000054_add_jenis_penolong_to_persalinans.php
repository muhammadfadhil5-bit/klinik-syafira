<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec SATUSEHAT Tahap 1, B3 (Playbook INC bab 5 butir 2, Lampiran 2): jenis penolong persalinan. Hanya menambah kolom (nullable).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persalinans', function (Blueprint $table) {
            $table->string('jenis_penolong', 20)->nullable()->after('penolong_id');
        });
    }

    public function down(): void
    {
        Schema::table('persalinans', fn (Blueprint $table) => $table->dropColumn('jenis_penolong'));
    }
};
