<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->unique()->after('name');
            $table->string('role', 20)->default('pendaftaran')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
            $table->timestamp('last_login_at')->nullable();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
        });

        Schema::create('polis', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 10)->unique();
            $table->string('nama');
            $table->string('warna', 20)->default('teal');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('penjamins', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('jenis', 20)->default('umum'); // umum, bpjs, asuransi, perusahaan
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('dokters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('poli_id')->constrained();
            $table->string('nama');
            $table->string('sip')->nullable();
            $table->string('spesialis')->nullable();
            $table->string('telepon', 20)->nullable();
            $table->decimal('tarif_konsul', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tindakans', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama');
            $table->string('kategori')->nullable();
            $table->decimal('tarif', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('obats', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama');
            $table->string('kategori')->nullable();
            $table->string('satuan', 20)->default('Tablet');
            $table->decimal('harga_beli', 12, 2)->default(0);
            $table->decimal('harga_jual', 12, 2)->default(0);
            $table->integer('stok')->default(0);
            $table->integer('stok_minimal')->default(10);
            $table->date('expired_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('obat_mutasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obat_id')->constrained()->cascadeOnDelete();
            $table->string('jenis', 10); // masuk, keluar, koreksi
            $table->integer('qty');
            $table->integer('stok_akhir');
            $table->string('keterangan')->nullable();
            $table->string('referensi')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('icd10s', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 10)->unique();
            $table->string('nama');
            $table->timestamps();
        });

        Schema::create('pasiens', function (Blueprint $table) {
            $table->id();
            $table->string('no_rm', 20)->unique();
            $table->string('nik', 20)->nullable()->index();
            $table->string('nama')->index();
            $table->char('jenis_kelamin', 1); // L / P
            $table->string('tempat_lahir')->nullable();
            $table->date('tanggal_lahir');
            $table->string('golongan_darah', 3)->nullable();
            $table->string('agama', 20)->nullable();
            $table->string('pekerjaan')->nullable();
            $table->string('status_nikah', 20)->nullable();
            $table->text('alamat')->nullable();
            $table->string('telepon', 20)->nullable();
            $table->foreignId('penjamin_id')->nullable()->constrained()->nullOnDelete();
            $table->string('no_kartu', 30)->nullable();
            $table->string('alergi')->nullable();
            $table->timestamps();
        });

        Schema::create('kunjungans', function (Blueprint $table) {
            $table->id();
            $table->string('no_registrasi', 25)->unique();
            $table->foreignId('pasien_id')->constrained();
            $table->foreignId('poli_id')->constrained();
            $table->foreignId('dokter_id')->constrained();
            $table->foreignId('penjamin_id')->constrained();
            $table->date('tanggal')->index();
            $table->unsignedInteger('no_antrian');
            $table->string('jenis', 10)->default('baru'); // baru / lama
            $table->text('keluhan')->nullable();
            $table->string('status', 15)->default('menunggu')->index();
            // menunggu, dipanggil, diperiksa, farmasi, kasir, selesai, batal
            $table->timestamp('dipanggil_at')->nullable();
            $table->timestamp('selesai_periksa_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tanggal', 'poli_id', 'no_antrian']);
        });

        Schema::create('pemeriksaans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('tekanan_darah', 10)->nullable();
            $table->unsignedSmallInteger('nadi')->nullable();
            $table->decimal('suhu', 4, 1)->nullable();
            $table->unsignedSmallInteger('respirasi')->nullable();
            $table->unsignedSmallInteger('spo2')->nullable();
            $table->decimal('berat_badan', 5, 1)->nullable();
            $table->decimal('tinggi_badan', 5, 1)->nullable();
            $table->text('subjektif')->nullable();
            $table->text('objektif')->nullable();
            $table->text('asesmen')->nullable();
            $table->text('plan')->nullable();
            $table->string('tindak_lanjut', 20)->default('pulang'); // pulang, kontrol, rujuk
            $table->date('tanggal_kontrol')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('kunjungan_diagnosas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kunjungan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('icd10_id')->constrained();
            $table->string('jenis', 10)->default('primer');
            $table->timestamps();
        });

        Schema::create('kunjungan_tindakans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kunjungan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tindakan_id')->constrained();
            $table->unsignedInteger('qty')->default(1);
            $table->decimal('tarif', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });

        Schema::create('reseps', function (Blueprint $table) {
            $table->id();
            $table->string('no_resep', 25)->unique();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 15)->default('menunggu'); // menunggu, disiapkan, diserahkan
            $table->text('catatan')->nullable();
            $table->foreignId('apoteker_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diserahkan_at')->nullable();
            $table->timestamps();
        });

        Schema::create('resep_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resep_id')->constrained()->cascadeOnDelete();
            $table->foreignId('obat_id')->constrained();
            $table->unsignedInteger('qty');
            $table->string('aturan_pakai')->nullable();
            $table->decimal('harga', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });

        Schema::create('pembayarans', function (Blueprint $table) {
            $table->id();
            $table->string('no_invoice', 25)->unique();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('biaya_konsul', 12, 2)->default(0);
            $table->decimal('biaya_tindakan', 12, 2)->default(0);
            $table->decimal('biaya_obat', 12, 2)->default(0);
            $table->decimal('biaya_admin', 12, 2)->default(0);
            $table->decimal('diskon', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('ditanggung_penjamin', 12, 2)->default(0);
            $table->decimal('bayar', 12, 2)->default(0);
            $table->decimal('kembali', 12, 2)->default(0);
            $table->string('metode', 15)->default('tunai'); // tunai, debit, qris, transfer, penjamin
            $table->foreignId('kasir_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['pembayarans', 'resep_items', 'reseps', 'kunjungan_tindakans', 'kunjungan_diagnosas',
            'pemeriksaans', 'kunjungans', 'pasiens', 'icd10s', 'obat_mutasis', 'obats', 'tindakans',
            'dokters', 'penjamins', 'polis', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['username', 'role', 'is_active', 'last_login_at']));
    }
};
