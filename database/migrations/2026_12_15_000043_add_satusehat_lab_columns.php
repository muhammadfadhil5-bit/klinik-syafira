<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tindakans', function (Blueprint $t) {
            $t->string('loinc', 20)->nullable();
            $t->string('spesimen', 10)->nullable();
        });
        Schema::table('penunjang_parameters', fn (Blueprint $t) => $t->string('loinc', 20)->nullable());
        Schema::table('order_penunjangs', fn (Blueprint $t) => $t->json('ss_resources')->nullable());
    }

    public function down(): void
    {
        Schema::table('tindakans', fn (Blueprint $t) => $t->dropColumn(['loinc', 'spesimen']));
        Schema::table('penunjang_parameters', fn (Blueprint $t) => $t->dropColumn('loinc'));
        Schema::table('order_penunjangs', fn (Blueprint $t) => $t->dropColumn('ss_resources'));
    }
};
