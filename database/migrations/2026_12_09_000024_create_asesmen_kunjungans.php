<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asesmen awal rawat jalan terstruktur (standar akreditasi): riwayat, psikososial-spiritual, fungsional,
 * skrining gizi, pemeriksaan fisik per sistem, kebutuhan edukasi, rencana pulang, persetujuan umum.
 * Isian disimpan sebagai JSON sesuai katalog App\Models\Asesmen::katalog().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asesmen_kunjungans', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->unsignedTinyInteger('skor_gizi')->nullable();
            $table->unsignedTinyInteger('kelengkapan')->default(0); // persen item wajib terisi
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asesmen_kunjungans');
    }
};
