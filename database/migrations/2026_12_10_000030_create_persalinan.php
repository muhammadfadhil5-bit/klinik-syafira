<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul persalinan (ruang bersalin / VK): unit VK adalah poli bertanda vk (pemeriksaan, tindakan, resep, kasir & rawat inap
 * memakai alur yang sama). Per kunjungan dicatat data obstetri & tahapan kala I–IV, observasi partograf (DJJ, pembukaan,
 * penurunan kepala, his, tanda vital ibu, pemantauan kala IV) dan bayi yang lahir (APGAR, antropometri, IMD, vit K, HB0).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->boolean('vk')->default(false)->after('igd');
        });

        Schema::create('persalinans', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('masuk_at');
            $table->string('cara_datang', 12)->default('sendiri');
            $table->string('rujukan_dari', 150)->nullable();
            $table->unsignedTinyInteger('gravida');
            $table->unsignedTinyInteger('para')->default(0);
            $table->unsignedTinyInteger('abortus')->default(0);
            $table->date('hpht')->nullable();
            $table->date('hpl')->nullable();
            $table->string('ketuban', 5)->default('utuh');          // utuh | pecah
            $table->timestamp('ketuban_pecah_at')->nullable();
            $table->string('status', 10)->default('kala1');        // kala1 | kala2 | kala3 | kala4 | selesai | rujuk
            $table->timestamp('lengkap_at')->nullable();            // pembukaan lengkap = mulai kala II
            $table->timestamp('lahir_at')->nullable();              // bayi (pertama) lahir = mulai kala III
            $table->timestamp('plasenta_at')->nullable();           // plasenta lahir = mulai kala IV
            $table->boolean('plasenta_lengkap')->nullable();
            $table->unsignedTinyInteger('laserasi')->nullable();     // derajat robekan perineum 0–4
            $table->unsignedSmallInteger('perdarahan_ml')->nullable();
            $table->string('jenis_persalinan', 12)->nullable();    // spontan | vakum | sungsang | sc
            $table->string('keadaan_ibu', 12)->nullable();          // baik | komplikasi | meninggal
            $table->string('disposisi', 12)->nullable();            // nifas | rawat_inap | pulang | rujuk | meninggal
            $table->string('catatan', 500)->nullable();
            $table->timestamp('selesai_at')->nullable();
            $table->foreignId('penolong_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('persalinan_observasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('persalinan_id')->constrained()->cascadeOnDelete();
            $table->timestamp('waktu');
            $table->unsignedTinyInteger('djj')->nullable();
            $table->unsignedTinyInteger('pembukaan')->nullable();   // cm 0–10
            $table->unsignedTinyInteger('penurunan')->nullable();   // perlimaan 5/5 → 0/5
            $table->unsignedTinyInteger('his_per_10')->nullable();
            $table->unsignedTinyInteger('his_detik')->nullable();
            $table->string('air_ketuban', 1)->nullable();           // U J M D K
            $table->unsignedTinyInteger('molase')->nullable();      // 0–3
            $table->unsignedSmallInteger('td_sistolik')->nullable();
            $table->unsignedSmallInteger('td_diastolik')->nullable();
            $table->unsignedSmallInteger('nadi')->nullable();
            $table->decimal('suhu', 4, 1)->nullable();
            $table->string('kontraksi_uterus', 6)->nullable();      // kala IV: baik | lembek
            $table->unsignedSmallInteger('perdarahan_ml')->nullable();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('persalinan_bayis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('persalinan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pasien_id')->nullable()->constrained()->nullOnDelete(); // bayi hidup didaftarkan sebagai pasien
            $table->unsignedTinyInteger('urutan')->default(1);
            $table->timestamp('lahir_at');
            $table->char('jenis_kelamin', 1);
            $table->string('keadaan', 12)->default('hidup');        // hidup | meninggal (lahir mati)
            $table->unsignedSmallInteger('berat_gram')->nullable();
            $table->decimal('panjang_cm', 4, 1)->nullable();
            $table->decimal('lingkar_kepala_cm', 4, 1)->nullable();
            $table->unsignedTinyInteger('apgar_1')->nullable();
            $table->unsignedTinyInteger('apgar_5')->nullable();
            $table->boolean('imd')->default(false);
            $table->boolean('vit_k')->default(false);
            $table->boolean('hb0')->default(false);
            $table->boolean('salep_mata')->default(false);
            $table->string('kelainan', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('persalinan_bayis');
        Schema::dropIfExists('persalinan_observasis');
        Schema::dropIfExists('persalinans');
        Schema::table('polis', fn (Blueprint $table) => $table->dropColumn('vk'));
    }
};
