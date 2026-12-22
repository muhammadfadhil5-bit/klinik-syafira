<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Logo organisasi: dipakai di halaman login dan seluruh tampilan server pusat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisasis', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('penanggung_jawab');
        });
    }

    public function down(): void
    {
        Schema::table('organisasis', function (Blueprint $table) {
            $table->dropColumn('logo_path');
        });
    }
};
