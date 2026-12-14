<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modul penunjang: laboratorium & radiologi.
 * - Item pemeriksaan = master tindakan bertanda jenis_penunjang (lab|rad) sehingga tarif, kelompok tarif & poli eksekutif tetap berlaku.
 * - Parameter hasil lab (satuan & nilai rujukan) per item.
 * - Order dari dokter per kunjungan, item ber-tarif (masuk tagihan kasir), hasil per item.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tindakans', function (Blueprint $table) {
            $table->string('jenis_penunjang', 3)->nullable()->after('kategori'); // lab | rad
        });
        DB::table('tindakans')->where('kategori', 'Laboratorium')->update(['jenis_penunjang' => 'lab']);
        DB::table('tindakans')->where('kategori', 'Radiologi')->update(['jenis_penunjang' => 'rad']);

        Schema::create('penunjang_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tindakan_id')->constrained()->cascadeOnDelete();
            $table->string('nama', 100);
            $table->string('satuan', 30)->nullable();
            $table->decimal('rujukan_min', 12, 3)->nullable();
            $table->decimal('rujukan_max', 12, 3)->nullable();
            $table->string('rujukan_teks', 100)->nullable(); // mis. "Negatif", "L: 13–17 / P: 12–15"
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
        });

        Schema::create('order_penunjangs', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained();
            $table->foreignId('kunjungan_id')->constrained()->cascadeOnDelete();
            $table->string('jenis', 3); // lab | rad
            $table->string('no_order', 30)->unique();
            $table->string('status', 10)->default('diminta'); // diminta | diproses | selesai | batal
            $table->boolean('cito')->default(false);
            $table->string('catatan_klinis', 500)->nullable();
            $table->foreignId('dokter_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('diminta_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diproses_at')->nullable();
            $table->foreignId('diproses_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('selesai_at')->nullable();
            $table->foreignId('divalidasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kesimpulan', 1000)->nullable();
            $table->string('alasan_batal', 255)->nullable();
            $table->timestamps();
            $table->index(['outlet_id', 'jenis', 'status']);
        });

        Schema::create('order_penunjang_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_penunjang_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tindakan_id')->constrained();
            $table->decimal('tarif', 14, 2);
            $table->json('hasil')->nullable();     // lab: [{nama, nilai, satuan, rujukan, flag}] · rad: {temuan, kesan}
            $table->string('lampiran_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_penunjang_items');
        Schema::dropIfExists('order_penunjangs');
        Schema::dropIfExists('penunjang_parameters');
        Schema::table('tindakans', function (Blueprint $table) {
            $table->dropColumn('jenis_penunjang');
        });
    }
};
