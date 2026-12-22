<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal khusus dokter per tanggal (pengecualian dari jadwal mingguan):
 *  - tidak_hadir: dokter cuti/izin; pasien dialihkan ke dokter pengganti bila diisi
 *  - ubah_jam: dokter praktik dengan jam berbeda pada tanggal tersebut
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jadwal_khusus_dokters', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('dokter_id')->constrained('dokters')->cascadeOnDelete();
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('jenis', 15); // tidak_hadir | ubah_jam
            $table->string('jam_praktek', 20)->nullable();
            $table->foreignId('dokter_pengganti_id')->nullable()->constrained('dokters')->nullOnDelete();
            $table->string('keterangan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['dokter_id', 'tanggal_mulai', 'tanggal_selesai'], 'jadwal_khusus_dokter_tanggal_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_khusus_dokters');
    }
};
