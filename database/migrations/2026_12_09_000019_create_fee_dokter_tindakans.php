<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fee (jasa medis) khusus per dokter per tindakan. Menimpa "jasa medis tindakan (%)" default dokter.
 * jenis: persen (dari tarif yang ditagihkan) | nominal (rupiah per tindakan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_dokter_tindakans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dokter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tindakan_id')->constrained()->cascadeOnDelete();
            $table->string('jenis', 10);
            $table->decimal('nilai', 15, 2);
            $table->timestamps();
            $table->unique(['dokter_id', 'tindakan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_dokter_tindakans');
    }
};
