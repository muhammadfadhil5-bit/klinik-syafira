<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rujukans', fn (Blueprint $t) => $t->string('tujuan_perawatan', 12)->nullable());
    }

    public function down(): void
    {
        Schema::table('rujukans', fn (Blueprint $t) => $t->dropColumn('tujuan_perawatan'));
    }
};
