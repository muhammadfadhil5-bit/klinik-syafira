<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skrining loket diganti menjadi skrining visual (1 = stabil, 2 = prioritas/rentan, 3 = gawat darurat).
 * Kolom skrining rinci lama dipertahankan untuk data historis; skala_jatuh kini boleh kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skrining_kunjungans', function (Blueprint $table) {
            $table->unsignedTinyInteger('visual')->nullable()->after('kunjungan_id');
            $table->string('skala_jatuh', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('skrining_kunjungans', function (Blueprint $table) {
            $table->dropColumn('visual');
        });
    }
};
