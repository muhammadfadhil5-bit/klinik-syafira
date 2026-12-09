<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('icd10s', function (Blueprint $table) {
            // Termasuk daftar diagnosa yang wajib tuntas di FKTP (non-spesialistik) → rujukan wajib TACC
            $table->boolean('non_spesialis')->default(false)->after('nama');
        });

        Schema::create('rujukans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('jenis', 10); // spesialis | khusus (BPJS) | manual (non-BPJS)
            $table->string('kd_spesialis', 10)->nullable();
            $table->string('nm_spesialis', 100)->nullable();
            $table->string('kd_subspesialis', 10)->nullable();
            $table->string('nm_subspesialis', 100)->nullable();
            $table->string('kd_sarana', 10)->nullable();
            $table->string('nm_sarana', 100)->nullable();
            $table->string('kd_khusus', 10)->nullable();
            $table->string('nm_khusus', 100)->nullable();
            $table->string('kd_ppk', 20)->nullable();
            $table->string('nm_ppk', 150)->nullable();
            $table->string('alamat_ppk')->nullable();
            $table->string('telp_ppk', 30)->nullable();
            $table->date('tgl_est_rujuk')->nullable();
            $table->date('tgl_akhir_rujuk')->nullable();
            $table->smallInteger('kd_tacc')->nullable();
            $table->string('alasan_tacc', 100)->nullable();
            $table->text('catatan')->nullable();
            $table->string('no_rujukan', 30)->nullable();
            $table->string('status', 10)->default('draft'); // lokal | draft | terkirim | gagal
            $table->text('error')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rujukans');
        Schema::table('icd10s', fn (Blueprint $t) => $t->dropColumn('non_spesialis'));
    }
};
