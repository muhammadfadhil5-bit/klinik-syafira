<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Klasifikasi penjamin ke dalam kelompok tarif, beserta tarif khusus tindakan & obat.
 *
 * Harga untuk satu item = harga khusus (bila diatur) → atau tarif umum × (1 + persen kelompok / 100).
 * Penjamin tanpa kelompok memakai tarif umum. Porsi tanggungan dihitung dari persen & plafon penjamin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kelompok_tarifs', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->string('kode', 20)->unique();
            $table->string('nama', 100);
            $table->decimal('persen_tindakan', 6, 2)->default(0); // + naik / − diskon dari tarif umum
            $table->decimal('persen_obat', 6, 2)->default(0);
            $table->decimal('persen_konsul', 6, 2)->default(0);
            $table->string('keterangan', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Harga tetap per item; menimpa persen kelompok. item_type: tindakan | obat
        Schema::create('tarif_khusus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelompok_tarif_id')->constrained()->cascadeOnDelete();
            $table->string('item_type', 20);
            $table->unsignedBigInteger('item_id');
            $table->decimal('harga', 15, 2);
            $table->timestamps();
            $table->unique(['kelompok_tarif_id', 'item_type', 'item_id']);
            $table->index(['item_type', 'item_id']);
        });

        Schema::table('penjamins', function (Blueprint $table) {
            $table->foreignId('kelompok_tarif_id')->nullable()->after('jenis')->constrained()->nullOnDelete();
            $table->decimal('persen_tanggungan', 5, 2)->nullable()->after('kelompok_tarif_id'); // null = sesuai jenis (umum 0%, lainnya 100%)
            $table->decimal('plafon_kunjungan', 15, 2)->nullable()->after('persen_tanggungan');  // null = tanpa batas
        });
    }

    public function down(): void
    {
        Schema::table('penjamins', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kelompok_tarif_id');
            $table->dropColumn(['persen_tanggungan', 'plafon_kunjungan']);
        });
        Schema::dropIfExists('tarif_khusus');
        Schema::dropIfExists('kelompok_tarifs');
    }
};
