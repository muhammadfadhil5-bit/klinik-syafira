<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul ambulans: armada per outlet (status siap / bertugas / servis) dan penugasan (jemput gawat darurat, rujukan,
 * antar-jemput, jenazah) dengan waktu panggilan → berangkat → tiba di lokasi → selesai, odometer & kru. Saat selesai,
 * biaya (tarif dasar + per km, tindakan kategori "Ambulans") ditagihkan sebagai kunjungan unit ambulans (poli bertanda ambulans).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->boolean('ambulans')->default(false)->after('mcu');
        });

        Schema::create('ambulans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained();
            $table->string('kode', 20);
            $table->string('nopol', 15);
            $table->string('jenis', 15)->default('transport');      // transport | gawat_darurat | jenazah
            $table->string('status', 10)->default('siap');          // siap | bertugas | servis
            $table->unsignedInteger('odometer')->default(0);
            $table->string('keterangan', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['outlet_id', 'kode']);
        });

        Schema::create('ambulans_tugas', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->string('no_tugas', 30)->unique();
            $table->foreignId('ambulans_id')->nullable()->constrained('ambulans')->nullOnDelete();
            $table->foreignId('pasien_id')->constrained();
            $table->string('jenis', 15);                            // gawat_darurat | rujukan | antar_jemput | jenazah
            $table->boolean('darurat')->default(false);
            $table->string('pemohon', 100)->nullable();
            $table->string('telepon', 20)->nullable();
            $table->string('alamat_jemput', 255);
            $table->string('tujuan', 255);
            $table->string('kondisi', 500)->nullable();
            $table->string('sopir', 100)->nullable();
            $table->foreignId('pendamping_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('diminta');      // diminta | berangkat | tiba | selesai | batal
            $table->timestamp('diminta_at');
            $table->timestamp('berangkat_at')->nullable();
            $table->timestamp('tiba_at')->nullable();               // tiba di lokasi jemput
            $table->timestamp('selesai_at')->nullable();
            $table->unsignedInteger('km_awal')->nullable();
            $table->unsignedInteger('km_akhir')->nullable();
            $table->string('catatan', 500)->nullable();
            $table->string('alasan_batal', 255)->nullable();
            $table->foreignId('kunjungan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['outlet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ambulans_tugas');
        Schema::dropIfExists('ambulans');
        Schema::table('polis', fn (Blueprint $table) => $table->dropColumn('ambulans'));
    }
};
