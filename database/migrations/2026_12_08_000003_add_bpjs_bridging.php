<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->string('kd_poli_bpjs', 5)->nullable()->after('nama');
        });
        Schema::table('dokters', function (Blueprint $table) {
            $table->string('kd_dokter_bpjs', 20)->nullable()->after('sip');
        });
        Schema::table('kunjungans', function (Blueprint $table) {
            // null = bukan pasien BPJS; belum, terdaftar, terkirim, gagal_daftar, gagal_kirim, dibatalkan
            $table->string('bpjs_status', 15)->nullable()->index()->after('status');
            $table->string('bpjs_no_urut', 10)->nullable()->after('bpjs_status');
            $table->string('bpjs_no_kunjungan', 30)->nullable()->after('bpjs_no_urut');
            $table->text('bpjs_error')->nullable()->after('bpjs_no_kunjungan');
            $table->timestamp('bpjs_synced_at')->nullable()->after('bpjs_error');
        });

        Schema::create('bpjs_logs', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 10);
            $table->string('method', 6);
            $table->string('endpoint');
            $table->json('request')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->integer('meta_code')->nullable();
            $table->string('message')->nullable();
            $table->longText('response')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->foreignId('kunjungan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bpjs_logs');
        Schema::table('kunjungans', fn (Blueprint $t) => $t->dropColumn(['bpjs_status', 'bpjs_no_urut', 'bpjs_no_kunjungan', 'bpjs_error', 'bpjs_synced_at']));
        Schema::table('dokters', fn (Blueprint $t) => $t->dropColumn('kd_dokter_bpjs'));
        Schema::table('polis', fn (Blueprint $t) => $t->dropColumn('kd_poli_bpjs'));
    }
};
