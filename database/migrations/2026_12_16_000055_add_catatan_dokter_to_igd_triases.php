<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec Tahap 1 B4 (Playbook IGD): catatan dokter IGD yang dikirim ke SATUSEHAT.
 * Hanya menambah kolom (nullable), tidak mengubah kolom lama.
 *  - riwayat_perjalanan : bab 8 (ClinicalImpression SNOMED 312850006)
 *  - rasional_klinis    : bab 14 (ClinicalImpression TK000056)
 *  - kriteria_pulang    : bab 23 (Observation OC000055)
 *  - rencana_pulang     : bab 23 (CarePlan SNOMED 736372004)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('igd_triases', function (Blueprint $t) {
            $t->text('riwayat_perjalanan')->nullable();
            $t->text('rasional_klinis')->nullable();
            $t->string('kriteria_pulang', 20)->nullable();
            $t->text('rencana_pulang')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('igd_triases', function (Blueprint $t) {
            $t->dropColumn(['riwayat_perjalanan', 'rasional_klinis', 'kriteria_pulang', 'rencana_pulang']);
        });
    }
};
