<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABEL = ['pasiens', 'dokters', 'polis', 'ruangs', 'beds'];

    public function up(): void
    {
        foreach (self::TABEL as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->string('ss_mode', 10)->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABEL as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->dropColumn('ss_mode'));
        }
    }
};
