<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul fisioterapi: program terapi per pasien (rujukan dokter, asesmen awal — nyeri VAS, ROM, kekuatan otot, diagnosa
 * fisioterapi, tujuan & rencana jumlah sesi) dan sesi terapi. Tiap sesi adalah kunjungan di unit fisioterapi (poli bertanda
 * fisio) yang langsung masuk kasir; modalitas yang diberikan ditagihkan sebagai tindakan sesuai tarif penjamin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->boolean('fisio')->default(false)->after('vk');
        });

        Schema::create('fisio_programs', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->foreignId('pasien_id')->constrained();
            $table->foreignId('dokter_id')->constrained();          // dokter perujuk / penanggung jawab
            $table->foreignId('fisioterapis_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('mulai');
            $table->string('diagnosa_medis', 255);
            $table->foreignId('icd10_id')->nullable()->constrained('icd10s')->nullOnDelete();
            $table->text('keluhan');
            $table->unsignedTinyInteger('vas_awal')->nullable();    // nyeri 0–10
            $table->text('rom')->nullable();                        // lingkup gerak sendi
            $table->text('kekuatan_otot')->nullable();              // MMT 0–5
            $table->text('pemeriksaan_khusus')->nullable();
            $table->text('diagnosa_fisio');                         // impairment / limitasi aktivitas / restriksi partisipasi
            $table->text('tujuan')->nullable();
            $table->json('modalitas')->nullable();                  // id tindakan fisioterapi bawaan tiap sesi
            $table->unsignedTinyInteger('rencana_sesi')->default(8);
            $table->string('frekuensi', 30)->nullable();            // mis. 2× / minggu
            $table->string('status', 12)->default('aktif');         // aktif | selesai | dihentikan
            $table->unsignedTinyInteger('vas_akhir')->nullable();
            $table->text('evaluasi')->nullable();
            $table->timestamp('selesai_at')->nullable();
            $table->timestamps();
            $table->index(['outlet_id', 'status']);
        });

        Schema::create('fisio_sesis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fisio_program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sesi_ke');
            $table->timestamp('waktu');
            $table->unsignedTinyInteger('vas_sebelum')->nullable();
            $table->unsignedTinyInteger('vas_sesudah')->nullable();
            $table->text('catatan')->nullable();                    // respons pasien, progres, edukasi / home program
            $table->foreignId('fisioterapis_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fisio_sesis');
        Schema::dropIfExists('fisio_programs');
        Schema::table('polis', fn (Blueprint $table) => $table->dropColumn('fisio'));
    }
};
