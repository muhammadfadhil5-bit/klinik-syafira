<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const HARI = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu', 'libur'];

    public function up(): void
    {
        Schema::table('dokters', function (Blueprint $table) {
            foreach (self::HARI as $hari) {
                $table->string("jadwal_$hari", 30)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('dokters', fn (Blueprint $table) => $table->dropColumn(array_map(fn (string $h) => "jadwal_$h", self::HARI)));
    }
};
