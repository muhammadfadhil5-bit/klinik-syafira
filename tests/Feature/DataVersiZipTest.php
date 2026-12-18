<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Server yang sudah menjalankan versi zip harus bisa dimigrasi tanpa kehilangan alergi dan kode LOINC. */
class DataVersiZipTest extends TestCase
{
    use DatabaseTruncation;

    public function test_alergi_dan_kode_lab_versi_zip_dipindahkan(): void
    {
        $this->artisan('migrate:fresh');
        $pre = require database_path('migrations/2026_12_15_000041_simpan_data_alergi_versi_zip.php');
        $post = require database_path('migrations/2026_12_17_000044_pindahkan_data_versi_zip.php');

        // Bentuk tabel seperti di server versi zip
        Schema::drop('pasien_alergis');
        Schema::table('tindakans', fn (Blueprint $t) => $t->dropColumn(['loinc', 'spesimen']));
        Schema::table('tindakans', function (Blueprint $t) {
            $t->string('loinc_kode', 12)->nullable();
            $t->string('spesimen', 12)->nullable();
        });
        Schema::table('penunjang_parameters', fn (Blueprint $t) => $t->dropColumn('loinc'));
        Schema::table('penunjang_parameters', fn (Blueprint $t) => $t->string('loinc_kode', 12)->nullable());
        Schema::create('pasien_alergis', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id');
            $t->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $t->string('kategori', 12);
            $t->string('sistem', 10)->nullable();
            $t->string('kode', 20)->nullable();
            $t->string('nama', 150);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ss_id', 64)->nullable();
            $t->timestamps();
        });
        $pasien = DB::table('pasiens')->insertGetId(['uuid' => str_repeat('1', 26), 'no_rm' => '000001', 'nama' => 'Uji', 'jenis_kelamin' => 'L', 'tanggal_lahir' => '1990-01-01']);
        DB::table('pasien_alergis')->insert(['uuid' => str_repeat('2', 26), 'outlet_id' => 1, 'pasien_id' => $pasien, 'kategori' => 'makanan', 'sistem' => 'snomed', 'kode' => '227037002', 'nama' => 'Ikan']);
        DB::table('tindakans')->insert(['uuid' => str_repeat('3', 26), 'kode' => 'LAB-X', 'nama' => 'Urin', 'kategori' => 'Lab', 'tarif' => 1, 'loinc_kode' => '24356-8', 'spesimen' => 'urin']);

        $pre->up();
        (require database_path('migrations/2026_12_15_000042_create_pasien_alergis.php'))->up();
        Schema::table('tindakans', function (Blueprint $t) {
            $t->string('loinc', 20)->nullable();
            $t->string('spesimen', 10)->nullable();
        });
        Schema::table('penunjang_parameters', fn (Blueprint $t) => $t->string('loinc', 20)->nullable());
        $post->up();

        $this->assertDatabaseHas('pasien_alergis', ['pasien_id' => $pasien, 'kategori' => 'food', 'kode' => '227037002']);
        $this->assertDatabaseHas('tindakans', ['kode' => 'LAB-X', 'loinc' => '24356-8', 'spesimen' => 'urine']);
        $this->assertDatabaseHas('pasien_alergis_zip', ['nama' => 'Ikan']);

        Schema::drop('pasien_alergis_zip');
        Artisan::call('migrate:fresh');
    }
}
