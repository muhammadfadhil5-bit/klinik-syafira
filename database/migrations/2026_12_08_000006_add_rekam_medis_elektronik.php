<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pemeriksaans', function (Blueprint $t) {
            // Finalisasi = tanda tangan elektronik dokter; setelah final isi SOAP terkunci, koreksi lewat addendum
            $t->timestamp('final_at')->nullable()->after('user_id');
            $t->foreignId('final_by')->nullable()->after('final_at')->constrained('users')->nullOnDelete();
            $t->string('hash', 64)->nullable()->after('final_by');
        });

        Schema::table('pasiens', function (Blueprint $t) {
            $t->text('riwayat_penyakit')->nullable()->after('alergi');
            $t->text('riwayat_keluarga')->nullable()->after('riwayat_penyakit');
        });

        Schema::create('rme_addendums', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pemeriksaan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->text('isi');
            $t->string('alasan', 255);
            $t->timestamps();
        });

        Schema::create('rme_akses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $t->foreignId('kunjungan_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('aksi', 20); // lihat|cetak|addendum
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['pasien_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rme_akses');
        Schema::dropIfExists('rme_addendums');
        Schema::table('pasiens', fn (Blueprint $t) => $t->dropColumn(['riwayat_penyakit', 'riwayat_keluarga']));
        Schema::table('pemeriksaans', function (Blueprint $t) {
            $t->dropConstrainedForeignId('final_by');
            $t->dropColumn(['final_at', 'hash']);
        });
    }
};
