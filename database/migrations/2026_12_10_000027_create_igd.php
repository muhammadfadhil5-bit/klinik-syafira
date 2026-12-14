<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul IGD: unit IGD adalah poli bertanda igd (pemeriksaan, order penunjang, resep, kasir & rawat inap memakai alur yang sama),
 * ditambah catatan triase gawat darurat per kunjungan (survei primer ABCD, GCS, tanda vital, skala nyeri, level triase 1–5,
 * waktu tiba, waktu triase, disposisi) untuk mutu waktu tanggap IGD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->boolean('igd')->default(false)->after('eksekutif');
        });

        Schema::create('igd_triases', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('tiba_at');
            $table->string('cara_datang', 12);           // sendiri | keluarga | ambulans | rujukan | polisi
            $table->string('pengantar', 100)->nullable();
            $table->string('rujukan_dari', 150)->nullable();
            $table->string('jenis_kasus', 10)->default('non_trauma'); // trauma | non_trauma
            $table->string('mekanisme', 255)->nullable();
            $table->string('airway', 20)->nullable();
            $table->string('breathing', 20)->nullable();
            $table->string('circulation', 20)->nullable();
            $table->unsignedTinyInteger('gcs_e')->nullable();
            $table->unsignedTinyInteger('gcs_v')->nullable();
            $table->unsignedTinyInteger('gcs_m')->nullable();
            $table->unsignedSmallInteger('td_sistolik')->nullable();
            $table->unsignedSmallInteger('td_diastolik')->nullable();
            $table->unsignedSmallInteger('nadi')->nullable();
            $table->unsignedSmallInteger('respirasi')->nullable();
            $table->decimal('suhu', 4, 1)->nullable();
            $table->unsignedTinyInteger('spo2')->nullable();
            $table->unsignedTinyInteger('nyeri')->nullable();     // skala 0–10
            $table->unsignedTinyInteger('level')->nullable();     // 1 resusitasi … 5 tidak gawat; 0 = meninggal saat tiba (DOA)
            $table->unsignedTinyInteger('level_saran')->nullable();
            $table->string('alasan_level', 255)->nullable();      // wajib bila level lebih ringan dari saran sistem
            $table->timestamp('triase_at')->nullable();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disposisi', 12)->nullable();          // pulang | rawat_inap | rujuk | meninggal | aps
            $table->timestamp('disposisi_at')->nullable();
            $table->string('catatan_disposisi', 255)->nullable();
            $table->timestamps();
            $table->index(['outlet_id', 'tiba_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('igd_triases');
        Schema::table('polis', function (Blueprint $table) {
            $table->dropColumn('igd');
        });
    }
};
