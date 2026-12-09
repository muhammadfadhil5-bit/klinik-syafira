<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jejak audit revisi resep, tindakan, tagihan, dan pembayaran oleh farmasi atau kasir. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revisi_transaksis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->foreignId('kunjungan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('rawat_inap_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('bagian', 20); // resep | tindakan | tagihan | pembayaran | ranap_order
            $table->string('alasan', 255);
            $table->json('sebelum')->nullable();
            $table->json('sesudah')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['kunjungan_id', 'created_at']);
            $table->index(['rawat_inap_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisi_transaksis');
    }
};
