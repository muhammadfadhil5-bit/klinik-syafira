<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi realtime per outlet & peran (mis. "pasien baru di antrean kasir" untuk semua kasir outlet A),
 * atau per pengguna (dokter tujuan). Dikirim langsung lewat WebSocket (Reverb) dan disimpan agar tetap terlihat
 * setelah halaman dimuat ulang. Status dibaca disimpan per pengguna.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifikasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained();
            $table->string('role', 20)->nullable();                // tujuan per peran; null bila per pengguna
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // tujuan khusus satu pengguna
            $table->string('jenis', 30);
            $table->string('judul', 150);
            $table->string('pesan', 255)->nullable();
            $table->string('url', 255)->nullable();
            $table->string('level', 10)->default('info');           // info | penting | darurat
            $table->timestamp('created_at')->useCurrent();
            $table->index(['outlet_id', 'role', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('notifikasi_dibaca', function (Blueprint $table) {
            $table->foreignId('notifikasi_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('dibaca_at')->useCurrent();
            $table->primary(['notifikasi_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi_dibaca');
        Schema::dropIfExists('notifikasis');
    }
};
