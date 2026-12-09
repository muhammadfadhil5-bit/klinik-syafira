<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dokters', function (Blueprint $table) {
            $table->string('jam_praktek', 11)->nullable()->after('kd_dokter_bpjs'); // "08:00-14:00"
            $table->unsignedSmallInteger('kuota_harian')->default(30)->after('jam_praktek');
        });
        Schema::table('kunjungans', function (Blueprint $table) {
            $table->string('sumber', 12)->default('loket')->after('jenis'); // loket | mobile_jkn
            $table->string('jam_praktek', 11)->nullable()->after('sumber');
            // Pelaporan ke WS Antrean FKTP BPJS: null (tidak perlu) | terkirim | gagal
            $table->string('bpjs_antrean', 10)->nullable()->after('bpjs_synced_at');
            $table->text('bpjs_antrean_error')->nullable()->after('bpjs_antrean');
        });
    }

    public function down(): void
    {
        Schema::table('kunjungans', fn (Blueprint $t) => $t->dropColumn(['sumber', 'jam_praktek', 'bpjs_antrean', 'bpjs_antrean_error']));
        Schema::table('dokters', fn (Blueprint $t) => $t->dropColumn(['jam_praktek', 'kuota_harian']));
    }
};
