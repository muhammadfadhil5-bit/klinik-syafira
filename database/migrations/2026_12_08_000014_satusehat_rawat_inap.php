<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bridging SATUSEHAT rawat inap: status kirim per episode, Location ruang (ward) & bed, log per episode. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rawat_inaps', function (Blueprint $t) {
            $t->string('ss_status', 12)->nullable()->after('user_id');
            $t->string('ss_encounter_id', 64)->nullable()->after('ss_status');
            $t->json('ss_resources')->nullable()->after('ss_encounter_id');
            $t->string('ss_error', 500)->nullable()->after('ss_resources');
            $t->timestamp('ss_synced_at')->nullable()->after('ss_error');
            $t->index('ss_status');
        });
        Schema::table('ruangs', fn (Blueprint $t) => $t->string('ss_location_id', 64)->nullable()->after('tarif_harian'));
        Schema::table('beds', fn (Blueprint $t) => $t->string('ss_location_id', 64)->nullable()->after('status'));
        Schema::table('satusehat_logs', fn (Blueprint $t) => $t->foreignId('rawat_inap_id')->nullable()->after('kunjungan_id')->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('satusehat_logs', fn (Blueprint $t) => $t->dropConstrainedForeignId('rawat_inap_id'));
        Schema::table('beds', fn (Blueprint $t) => $t->dropColumn('ss_location_id'));
        Schema::table('ruangs', fn (Blueprint $t) => $t->dropColumn('ss_location_id'));
        Schema::table('rawat_inaps', function (Blueprint $t) {
            $t->dropIndex(['ss_status']);
            $t->dropColumn(['ss_status', 'ss_encounter_id', 'ss_resources', 'ss_error', 'ss_synced_at']);
        });
    }
};
