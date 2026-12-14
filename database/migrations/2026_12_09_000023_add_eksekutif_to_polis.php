<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Poli eksekutif (VIP): kenaikan tarif konsul & tindakan dalam persen, plus biaya layanan tetap per kunjungan.
 * Hanya dapat dipakai bila outlet mencentang layanan "poli_eksekutif"; pasien BPJS tidak dilayani di poli ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->boolean('eksekutif')->default(false)->after('imunisasi');
            $table->decimal('persen_eksekutif', 6, 2)->default(0)->after('eksekutif');
            $table->decimal('biaya_layanan', 15, 2)->default(0)->after('persen_eksekutif');
        });
    }

    public function down(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->dropColumn(['eksekutif', 'persen_eksekutif', 'biaya_layanan']);
        });
    }
};
