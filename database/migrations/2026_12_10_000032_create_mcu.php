<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul medical check-up: paket MCU adalah tindakan berkategori "Paket MCU" (harga ikut tarif penjamin / harga khusus
 * perusahaan) berisi item laboratorium & radiologi. Peserta MCU adalah kunjungan unit MCU (poli bertanda mcu) dengan
 * lembar pemeriksaan: anamnesis, pemeriksaan fisik, kesimpulan kelaikan (fit / fit dengan catatan / sementara tidak fit /
 * tidak fit) dan saran, divalidasi dokter setelah seluruh hasil penunjang selesai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->boolean('mcu')->default(false)->after('fisio');
        });

        Schema::create('mcu_paket_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paket_id')->constrained('tindakans')->cascadeOnDelete();
            $table->foreignId('tindakan_id')->constrained('tindakans')->cascadeOnDelete();
            $table->unique(['paket_id', 'tindakan_id']);
        });

        Schema::create('mcu_pemeriksaans', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('paket_id')->constrained('tindakans');
            $table->string('keperluan', 20)->default('kerja');     // kerja | pra_kerja | sekolah | haji | sim | umum
            $table->string('instansi', 150)->nullable();            // perusahaan / sekolah pemohon
            $table->string('jabatan', 100)->nullable();
            $table->json('anamnesis')->nullable();
            $table->json('fisik')->nullable();
            $table->string('kategori', 12)->nullable();             // fit | fit_catatan | sementara | tidak_fit
            $table->text('temuan')->nullable();
            $table->text('saran')->nullable();
            $table->foreignId('diperiksa_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('divalidasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('divalidasi_at')->nullable();
            $table->timestamps();
            $table->index(['outlet_id', 'instansi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcu_pemeriksaans');
        Schema::dropIfExists('mcu_paket_items');
        Schema::table('polis', fn (Blueprint $table) => $table->dropColumn('mcu'));
    }
};
