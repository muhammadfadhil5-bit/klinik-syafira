<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modul rawat inap: ruang & tempat tidur, admisi, riwayat kamar, CPPT, tagihan berjalan,
 * deposit, pulang & resume. Hanya aktif di outlet yang profilnya menyediakan rawat inap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ruangs', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->string('kode', 10);
            $t->string('nama', 100);
            $t->string('kelas', 10);                 // vip, 1, 2, 3, isolasi
            $t->decimal('tarif_harian', 15, 2);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['outlet_id', 'kode']);
        });
        Schema::create('beds', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->foreignId('ruang_id')->constrained()->cascadeOnDelete();
            $t->string('kode', 15);
            $t->string('status', 12)->default('kosong'); // kosong, terisi, dibersihkan, rusak
            $t->timestamps();
            $t->unique(['ruang_id', 'kode']);
        });

        Schema::create('rawat_inaps', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->foreignId('outlet_id')->constrained('outlets');
            $t->string('no_ranap', 25)->unique();
            $t->foreignId('pasien_id')->constrained();
            $t->foreignId('kunjungan_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('penjamin_id')->constrained();
            $t->foreignId('dokter_id')->constrained();         // DPJP
            $t->foreignId('bed_id')->nullable()->constrained()->nullOnDelete();
            $t->string('asal', 12)->default('poli');           // poli, igd, rujukan, langsung
            $t->string('diagnosa_masuk')->nullable();
            $t->string('diet', 100)->nullable();
            $t->text('catatan_admisi')->nullable();
            $t->dateTime('masuk_at');
            $t->dateTime('keluar_at')->nullable();
            $t->string('status', 15)->default('dirawat');     // dirawat, pulang (menunggu bayar), lunas, batal
            $t->string('cara_pulang', 15)->nullable();         // sembuh, membaik, rujuk, aps, meninggal
            $t->foreignId('icd10_id')->nullable()->constrained('icd10s')->nullOnDelete(); // diagnosa utama akhir
            $t->text('resume')->nullable();
            $t->text('obat_pulang')->nullable();
            $t->text('instruksi_pulang')->nullable();
            $t->date('tanggal_kontrol')->nullable();
            // Pelunasan
            $t->string('no_invoice', 30)->nullable()->unique();
            $t->decimal('total', 15, 2)->default(0);
            $t->decimal('diskon', 15, 2)->default(0);
            $t->decimal('ditanggung_penjamin', 15, 2)->default(0);
            $t->decimal('deposit_dipakai', 15, 2)->default(0);
            $t->decimal('dibayar', 15, 2)->default(0);       // tunai/non-tunai saat pelunasan (negatif = dikembalikan)
            $t->string('metode', 15)->nullable();
            $t->dateTime('lunas_at')->nullable();
            $t->foreignId('kasir_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['outlet_id', 'status']);
        });
        Schema::create('ranap_kamars', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rawat_inap_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bed_id')->constrained();
            $t->string('kelas', 10);
            $t->decimal('tarif_harian', 15, 2);
            $t->dateTime('mulai');
            $t->dateTime('selesai')->nullable();
            $t->string('alasan')->nullable();
        });
        Schema::create('ranap_cppts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rawat_inap_id')->constrained()->cascadeOnDelete();
            $t->dateTime('waktu');
            $t->string('profesi', 10);                         // dokter, perawat, bidan, gizi, farmasi
            $t->text('subjektif')->nullable();
            $t->text('objektif')->nullable();
            $t->text('asesmen')->nullable();
            $t->text('plan')->nullable();
            $t->text('instruksi')->nullable();
            $t->string('tekanan_darah', 10)->nullable();
            $t->unsignedSmallInteger('nadi')->nullable();
            $t->decimal('suhu', 4, 1)->nullable();
            $t->unsignedTinyInteger('respirasi')->nullable();
            $t->unsignedTinyInteger('spo2')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('verifikasi_dpjp_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('verifikasi_dpjp_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ranap_tagihans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rawat_inap_id')->constrained()->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('jenis', 10);                           // kamar, visite, tindakan, obat, lain
            $t->string('uraian');
            $t->decimal('qty', 10, 2)->default(1);
            $t->decimal('harga', 15, 2);
            $t->decimal('subtotal', 15, 2);
            $t->foreignId('obat_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('tindakan_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('dokter_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('ranap_deposits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rawat_inap_id')->constrained()->cascadeOnDelete();
            $t->dateTime('tanggal');
            $t->decimal('jumlah', 15, 2);
            $t->string('metode', 15);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        $now = now();
        DB::table('akuns')->insertOrIgnore([
            ['kode' => '2-1200', 'nama' => 'Uang Muka (Deposit) Pasien', 'tipe' => 'kewajiban', 'saldo_normal' => 'K', 'kode_sistem' => 'uang_muka', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '4-1500', 'nama' => 'Pendapatan Kamar Rawat Inap', 'tipe' => 'pendapatan', 'saldo_normal' => 'K', 'kode_sistem' => 'pend_kamar', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '4-1600', 'nama' => 'Pendapatan Visite Dokter', 'tipe' => 'pendapatan', 'saldo_normal' => 'K', 'kode_sistem' => 'pend_visite', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        DB::table('akuns')->whereIn('kode_sistem', ['uang_muka', 'pend_kamar', 'pend_visite'])->delete();
        foreach (['ranap_deposits', 'ranap_tagihans', 'ranap_cppts', 'ranap_kamars', 'rawat_inaps', 'beds', 'ruangs'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
