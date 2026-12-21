<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasiens', function (Blueprint $t) {
            $t->string('no_rm_lama', 20)->nullable()->index();
            $t->string('no_keluarga_lama', 20)->nullable()->index();
            $t->string('sumber_data', 10)->default('aplikasi');
            $t->date('tanggal_lahir')->nullable()->change();
        });
    }

    public function down(): void
    {
        // tanggal_lahir dibiarkan boleh kosong: pasien lama yang sudah masuk tidak punya tanggal lahir.
        Schema::table('pasiens', fn (Blueprint $t) => $t->dropColumn(['no_rm_lama', 'no_keluarga_lama', 'sumber_data']));
    }
};
