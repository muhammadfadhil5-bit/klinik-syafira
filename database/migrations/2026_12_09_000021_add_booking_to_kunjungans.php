<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Booking pendaftaran: kunjungan berstatus "booking" (nomor antrean sudah diberikan) sampai pasien check-in di loket.
 * Booking yang tidak check-in sampai akhir hari dibatalkan otomatis (kunjungan:booking-kedaluwarsa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kunjungans', function (Blueprint $table) {
            $table->string('kode_booking', 12)->nullable()->unique()->after('no_registrasi');
            $table->timestamp('checkin_at')->nullable()->after('dipanggil_at');
        });
    }

    public function down(): void
    {
        Schema::table('kunjungans', function (Blueprint $table) {
            $table->dropUnique(['kode_booking']);
            $table->dropColumn(['kode_booking', 'checkin_at']);
        });
    }
};
