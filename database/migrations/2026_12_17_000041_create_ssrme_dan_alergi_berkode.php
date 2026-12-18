<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak akses RME Nasional SATUSEHAT (SSRME). Nama berkas sengaja tidak diubah: server yang sudah
 * menjalankan versi zip menganggap migrasi ini selesai dan tabel ssrme_akses sudah ada di sana.
 */
return new class extends Migration
{
    public function up(): void
    {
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
    }
};
