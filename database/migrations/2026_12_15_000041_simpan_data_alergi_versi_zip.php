<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hanya untuk server yang pernah memakai versi zip: tabel alergi & kolom spesimennya disisihkan agar
 * migrasi alergi/lab berikutnya bisa berjalan. Di instalasi lain migrasi ini tidak melakukan apa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pasien_alergis', 'outlet_id')) {
            return;
        }

        // Disalin lalu dihapus (bukan diganti nama) karena nama foreign key lama akan bentrok dengan tabel baru.
        DB::statement('CREATE TABLE pasien_alergis_zip AS SELECT * FROM pasien_alergis');
        Schema::drop('pasien_alergis');
        Schema::table('tindakans', fn (Blueprint $table) => $table->renameColumn('spesimen', 'spesimen_zip'));
    }

    public function down(): void {}
};
