<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pemeriksaans', function (Blueprint $t) {
            $t->string('keluhan_snomed', 20)->nullable()->after('subjektif');
        });
    }

    public function down(): void
    {
        Schema::table('pemeriksaans', function (Blueprint $t) {
            $t->dropColumn('keluhan_snomed');
        });
    }
};
