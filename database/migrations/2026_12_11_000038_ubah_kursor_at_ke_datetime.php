<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kursor penarikan memakai nilai awal '1970-01-01 00:00:00' untuk baris tanpa waktu ubah. Kolom TIMESTAMP menolak
 * nilai itu di zona waktu di atas UTC (WIB), sehingga diganti DATETIME.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sinkron_kursors', fn (Blueprint $t) => $t->dateTime('kursor_at')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('sinkron_kursors', fn (Blueprint $t) => $t->timestamp('kursor_at')->nullable()->change());
    }
};
