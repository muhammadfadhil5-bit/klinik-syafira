<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Juknis SATUSEHAT Rekam Medis Elektronik (SSRME) v2.0:
 *  - alergi pasien berkode (KFA zat aktif / SNOMED) agar terkirim sebagai AllergyIntolerance
 *  - kode LOINC pemeriksaan lab/radiologi & parameter hasil agar terkirim sebagai ServiceRequest, Specimen, Observation, DiagnosticReport
 *  - jejak akses RME Nasional (CHLink consent / bypass darurat → SHLink)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pasien_alergis', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $table->string('kategori', 12);              // obat | makanan | lingkungan
            $table->string('sistem', 10)->nullable();     // kfa | snomed (null = belum berkode)
            $table->string('kode', 20)->nullable();
            $table->string('nama', 150);
            $table->string('reaksi', 255)->nullable();
            $table->foreignId('kunjungan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ss_id', 64)->nullable();       // id AllergyIntolerance di SATUSEHAT
            $table->timestamps();
        });

        Schema::table('tindakans', function (Blueprint $table) {
            $table->string('loinc_kode', 12)->nullable()->after('icd9_kode');
            $table->string('spesimen', 12)->nullable()->after('loinc_kode');
        });

        Schema::table('penunjang_parameters', function (Blueprint $table) {
            $table->string('loinc_kode', 12)->nullable()->after('nama');
        });

        Schema::create('ssrme_akses', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $table->foreignId('kunjungan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('dokter_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('jenis', 10);                   // normal | darurat
            $table->string('status', 12);                  // menunggu | dibuka | gagal
            $table->string('alasan', 500)->nullable();
            $table->string('pengantar_nama', 100)->nullable();
            $table->string('pengantar_hubungan', 50)->nullable();
            $table->string('pengantar_telepon', 30)->nullable();
            $table->string('shlink_id', 100)->nullable();
            $table->string('consent_id', 100)->nullable();
            $table->timestamp('kedaluwarsa_at')->nullable();
            $table->timestamp('dibuka_at')->nullable();
            $table->unsignedSmallInteger('jumlah_dibuka')->default(0);
            $table->string('request_id', 100)->nullable();
            $table->string('galat', 500)->nullable();
            $table->timestamps();
            $table->index(['outlet_id', 'pasien_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ssrme_akses');
        Schema::table('penunjang_parameters', fn (Blueprint $table) => $table->dropColumn('loinc_kode'));
        Schema::table('tindakans', fn (Blueprint $table) => $table->dropColumn(['loinc_kode', 'spesimen']));
        Schema::dropIfExists('pasien_alergis');
    }
};
