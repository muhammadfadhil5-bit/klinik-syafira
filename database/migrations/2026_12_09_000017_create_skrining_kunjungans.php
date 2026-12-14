<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skrining awal di loket pendaftaran: kegawatdaruratan, batuk/infeksi menular, risiko jatuh, nyeri, dan pasien prioritas.
 * Satu skrining per kunjungan. Terminologi mengikuti modul Asesmen Awal & Skrining SATUSEHAT (lihat App\Models\Skrining).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skrining_kunjungans', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();

            // Kegawatdaruratan: daftar tanda bahaya yang ditemukan (kosong = tidak ada)
            $table->json('tanda_gawat')->nullable();

            // Skrining batuk (Questionnaire SATUSEHAT Q0008) + gejala infeksi menular
            $table->boolean('batuk')->default(false);
            $table->boolean('batuk_2_minggu')->default(false);
            $table->boolean('demam')->default(false);
            $table->boolean('keringat_malam')->default(false);
            $table->boolean('riwayat_wabah')->default(false);
            $table->boolean('obat_jangka_panjang')->default(false);
            $table->boolean('bb_turun')->default(false);
            $table->boolean('ruam')->default(false);

            // Risiko jatuh: skala sesuai umur (morse | humpty_dumpty), skor total, rincian item
            $table->string('skala_jatuh', 20);
            $table->unsignedSmallInteger('skor_jatuh')->default(0);
            $table->json('item_jatuh')->nullable();

            // Nyeri: skala (nrs | wong_baker) & skor 0–10, lokasi
            $table->boolean('nyeri')->default(false);
            $table->string('skala_nyeri', 20)->nullable();
            $table->unsignedTinyInteger('skor_nyeri')->nullable();
            $table->string('lokasi_nyeri', 100)->nullable();

            // Pasien prioritas (lansia otomatis dari umur; lainnya dipilih petugas)
            $table->json('prioritas')->nullable();

            $table->string('catatan', 500)->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skrining_kunjungans');
    }
};
