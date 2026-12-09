<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasiens', fn (Blueprint $t) => $t->string('ihs_number', 20)->nullable()->after('no_kartu'));
        Schema::table('dokters', function (Blueprint $t) {
            $t->string('nik', 16)->nullable()->after('nama');
            $t->string('ihs_number', 20)->nullable()->after('nik');
        });
        Schema::table('polis', fn (Blueprint $t) => $t->string('ss_location_id', 64)->nullable()->after('kd_poli_bpjs'));

        Schema::table('kunjungans', function (Blueprint $t) {
            $t->string('ss_status', 12)->nullable()->after('bpjs_antrean_error'); // belum|terkirim|gagal
            $t->string('ss_encounter_id', 64)->nullable()->after('ss_status');
            $t->json('ss_resources')->nullable()->after('ss_encounter_id'); // id resource terkirim (idempoten saat kirim ulang)
            $t->string('ss_error', 500)->nullable()->after('ss_resources');
            $t->timestamp('ss_synced_at')->nullable()->after('ss_error');
            $t->index('ss_status');
        });

        Schema::create('satusehat_logs', function (Blueprint $t) {
            $t->id();
            $t->string('mode', 10);
            $t->string('method', 6);
            $t->string('endpoint');
            $t->longText('request')->nullable();
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->string('message', 500)->nullable();
            $t->longText('response')->nullable();
            $t->unsignedInteger('duration_ms')->default(0);
            $t->foreignId('kunjungan_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satusehat_logs');
        Schema::table('kunjungans', function (Blueprint $t) {
            $t->dropIndex(['ss_status']);
            $t->dropColumn(['ss_status', 'ss_encounter_id', 'ss_resources', 'ss_error', 'ss_synced_at']);
        });
        Schema::table('polis', fn (Blueprint $t) => $t->dropColumn('ss_location_id'));
        Schema::table('dokters', fn (Blueprint $t) => $t->dropColumn(['nik', 'ihs_number']));
        Schema::table('pasiens', fn (Blueprint $t) => $t->dropColumn('ihs_number'));
    }
};
