<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pemeriksaan mulut yang diminta Playbook Gigi bab 5: oklusi, torus palatinus, torus mandibularis, palatum, diastema, gigi anomali.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odontograms', function (Blueprint $t) {
            $t->json('mulut')->nullable()->after('catatan');
        });
    }

    public function down(): void
    {
        Schema::table('odontograms', function (Blueprint $t) {
            $t->dropColumn('mulut');
        });
    }
};
