<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar layanan per outlet (rawat jalan, IGD, rawat inap, laboratorium, radiologi, dst.).
 * Kolom rawat_inap tetap ada dan selalu sinkron dengan layanan "rawat_inap".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->json('layanan')->nullable()->after('kapasitas_tt');
        });

        foreach (DB::table('outlets')->get() as $outlet) {
            $layanan = ['rawat_jalan', 'farmasi'];
            if ($outlet->rawat_inap) {
                $layanan[] = 'rawat_inap';
            }
            if (DB::table('polis')->where('outlet_id', $outlet->id)->where('odontogram', true)->exists()) {
                $layanan[] = 'gigi';
            }
            if (DB::table('polis')->where('outlet_id', $outlet->id)->where('imunisasi', true)->exists()) {
                $layanan[] = 'imunisasi';
            }
            DB::table('outlets')->where('id', $outlet->id)->update(['layanan' => json_encode($layanan)]);
        }
    }

    public function down(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropColumn('layanan');
        });
    }
};
