<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Memindahkan isian versi zip ke kolom yang dipakai aplikasi. Data asal (pasien_alergis_zip, loinc_kode,
 * spesimen_zip) sengaja tidak dihapus. Alergi tanpa kode tetap ada di teks pasiens.alergi.
 */
return new class extends Migration
{
    private const KATEGORI = ['obat' => 'medication', 'makanan' => 'food', 'lingkungan' => 'environment'];

    public function up(): void
    {
        if (! Schema::hasTable('pasien_alergis_zip')) {
            return;
        }

        foreach (DB::table('pasien_alergis_zip')->whereNotNull('kode')->whereNotNull('sistem')->orderBy('id')->get() as $a) {
            DB::table('pasien_alergis')->insertOrIgnore([
                'uuid' => $a->uuid, 'pasien_id' => $a->pasien_id, 'kategori' => self::KATEGORI[$a->kategori] ?? $a->kategori,
                'sistem' => $a->sistem, 'kode' => $a->kode, 'nama' => $a->nama, 'user_id' => $a->user_id, 'ss_id' => $a->ss_id,
                'created_at' => $a->created_at, 'updated_at' => $a->updated_at,
            ]);
        }

        DB::table('tindakans')->whereNull('loinc')->update(['loinc' => DB::raw('loinc_kode')]);
        DB::table('penunjang_parameters')->whereNull('loinc')->update(['loinc' => DB::raw('loinc_kode')]);
        // Serum, plasma, dll. tidak dipetakan: aplikasi hanya mengenal darah dan urine, sisanya diisi manual.
        DB::table('tindakans')->where('spesimen_zip', 'darah')->update(['spesimen' => 'darah']);
        DB::table('tindakans')->where('spesimen_zip', 'urin')->update(['spesimen' => 'urine']);
    }

    public function down(): void {}
};
