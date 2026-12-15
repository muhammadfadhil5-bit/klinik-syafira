<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec SATUSEHAT Tahap 1, B2 (Playbook MCU v1.0 bab 14 butir 8 dan 9): hubungan dengan pekerjaan dan status kesehatan
// sebagai bagian kesimpulan dokter MCU. Hanya menambah kolom (nullable).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcu_pemeriksaans', function (Blueprint $table) {
            $table->string('hubungan_kerja', 5)->nullable()->after('saran');
            $table->string('hubungan_kerja_catatan', 500)->nullable()->after('hubungan_kerja');
            $table->string('status_kesehatan', 20)->nullable()->after('hubungan_kerja_catatan');
        });
    }

    public function down(): void
    {
        Schema::table('mcu_pemeriksaans', fn (Blueprint $table) => $table->dropColumn(['hubungan_kerja', 'hubungan_kerja_catatan', 'status_kesehatan']));
    }
};
