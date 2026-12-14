<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versi perubahan antrean sinkron: naik setiap data berubah lagi sebelum terkirim. Pengirim hanya menandai
 * terkirim bila versi tidak berubah selama pengiriman, sehingga perubahan di detik yang sama tidak hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sinkron_antreans', fn (Blueprint $t) => $t->unsignedInteger('versi')->default(1)->after('aksi'));
    }

    public function down(): void
    {
        Schema::table('sinkron_antreans', fn (Blueprint $t) => $t->dropColumn('versi'));
    }
};
