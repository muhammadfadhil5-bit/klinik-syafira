<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Menu Kepesertaan (spec Kepesertaan T1): kolom baru di pasiens, tabel anak (kontak darurat, pekerjaan,
 * asuransi, dokumen), master wilayah, dan penanda panggilan loket di kunjungans.
 * Pasien yang sudah ada sengaja TIDAK diberi kepesertaan_lengkap_at (D13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasiens', function (Blueprint $t) {
            $t->string('rk_no', 30)->nullable();
            $t->string('alamat_kk', 255)->nullable();
            $t->string('nik_ibu', 16)->nullable();
            $t->string('nama_ibu', 100)->nullable();
            $t->string('nik_ayah', 16)->nullable();
            $t->string('paspor', 30)->nullable();
            $t->unsignedTinyInteger('urutan_kelahiran')->nullable();
            $t->string('email', 100)->nullable();
            $t->string('telepon_rumah', 20)->nullable();
            $t->string('pendidikan', 50)->nullable();
            $t->string('status_keluarga', 50)->nullable();
            $t->string('kewarganegaraan', 3)->default('WNI');
            $t->string('negara', 3)->nullable();
            $t->string('etnis', 50)->nullable();
            $t->string('alamat_rt', 5)->nullable();
            $t->string('alamat_rw', 5)->nullable();
            $t->string('kelurahan_kode', 15)->nullable();
            $t->string('kode_pos', 10)->nullable();
            $t->boolean('ktp_sama_domisili')->default(true);
            $t->string('ktp_alamat', 255)->nullable();
            $t->string('ktp_rt', 5)->nullable();
            $t->string('ktp_rw', 5)->nullable();
            $t->string('ktp_kelurahan_kode', 15)->nullable();
            $t->string('ktp_kode_pos', 10)->nullable();
            $t->boolean('faskes_ini')->default(false);
            $t->string('status_bpjs', 255)->nullable();
            $t->json('prolanis')->nullable();
            $t->json('prb')->nullable();
            $t->json('penyakit_menular')->nullable();
            $t->timestamp('kepesertaan_lengkap_at')->nullable();
            // 'booking_online' (14 huruf) tidak muat di kolom lama sepanjang 10 karakter
            $t->string('sumber_data', 20)->default('aplikasi')->change();
        });

        Schema::table('kunjungans', function (Blueprint $t) {
            $t->timestamp('dipanggil_loket_at')->nullable();
        });

        Schema::create('wilayahs', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 15)->unique();
            $t->string('nama', 150);
            $t->string('tingkat', 12)->index(); // provinsi | kabupaten | kecamatan | kelurahan
            $t->string('induk_kode', 15)->nullable()->index();
            $t->timestamps();
        });

        Schema::create('pasien_kontak_darurats', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('pasien_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('nama', 100)->nullable();
            $t->string('jenis_kelamin', 1)->nullable();
            $t->string('golongan_darah', 3)->nullable();
            $t->string('alamat', 255)->nullable();
            $t->string('rt', 5)->nullable();
            $t->string('rw', 5)->nullable();
            $t->string('kelurahan_kode', 15)->nullable();
            $t->string('kode_pos', 10)->nullable();
            $t->string('telepon', 20)->nullable();
            $t->string('hp', 20)->nullable();
            $t->string('hubungan', 50)->nullable();
            $t->timestamps();
        });

        Schema::create('pasien_pekerjaans', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('pasien_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('pemberi_kerja', 150)->nullable();
            $t->string('alamat', 255)->nullable();
            $t->string('telepon', 20)->nullable();
            $t->string('email', 100)->nullable();
            $t->string('nomor_karyawan', 50)->nullable()->index();
            $t->string('departemen', 100)->nullable();
            $t->string('posisi', 100)->nullable();
            $t->string('lokasi_kerja', 150)->nullable();
            $t->timestamps();
        });

        Schema::create('pasien_asuransis', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $t->foreignId('penjamin_id')->constrained();
            $t->string('no_kartu', 30)->nullable();
            $t->boolean('utama')->default(false);
            $t->timestamps();
        });

        Schema::create('pasien_dokumens', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $t->string('jenis', 10); // ktp | kis | kk | foto
            $t->string('path', 255);
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['pasien_id', 'jenis']);
        });

        // U16: setiap pasien yang punya penjamin dibuatkan satu asuransi utama.
        DB::table('pasiens')->whereNotNull('penjamin_id')->orderBy('id')->chunkById(1000, function ($rows) {
            DB::table('pasien_asuransis')->insert($rows->map(fn ($p) => [
                'uuid' => (string) Str::ulid(), 'pasien_id' => $p->id, 'penjamin_id' => $p->penjamin_id,
                'no_kartu' => $p->no_kartu, 'utama' => true, 'created_at' => now(), 'updated_at' => now(),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pasien_dokumens');
        Schema::dropIfExists('pasien_asuransis');
        Schema::dropIfExists('pasien_pekerjaans');
        Schema::dropIfExists('pasien_kontak_darurats');
        Schema::dropIfExists('wilayahs');
        Schema::table('kunjungans', fn (Blueprint $t) => $t->dropColumn('dipanggil_loket_at'));
        Schema::table('pasiens', fn (Blueprint $t) => $t->string('sumber_data', 10)->default('aplikasi')->change());
        Schema::table('pasiens', fn (Blueprint $t) => $t->dropColumn([
            'rk_no', 'alamat_kk', 'nik_ibu', 'nama_ibu', 'nik_ayah', 'paspor', 'urutan_kelahiran', 'email', 'telepon_rumah', 'pendidikan',
            'status_keluarga', 'kewarganegaraan', 'negara', 'etnis', 'alamat_rt', 'alamat_rw', 'kelurahan_kode', 'kode_pos',
            'ktp_sama_domisili', 'ktp_alamat', 'ktp_rt', 'ktp_rw', 'ktp_kelurahan_kode', 'ktp_kode_pos', 'faskes_ini', 'status_bpjs',
            'prolanis', 'prb', 'penyakit_menular', 'kepesertaan_lengkap_at',
        ]));
    }
};
