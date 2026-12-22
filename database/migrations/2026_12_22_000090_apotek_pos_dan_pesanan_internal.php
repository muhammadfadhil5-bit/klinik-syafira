<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Outlet apotek:
 *  - penjualan_bebas (+ items): kasir POS apotek untuk pembeli umum tanpa resep
 *  - pesanan_internals (+ items): outlet klinik memesan obat ke outlet apotek, disetujui manajemen pusat,
 *    lalu dikirim lewat transfer stok antar-outlet
 *  - transfer_stok_items.hpp_asal: HPP di outlet pengirim bila harga transfer memakai markup apotek
 *  - akun sistem pend_antar_outlet: margin penjualan apotek ke outlet klinik
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penjualan_bebas', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->string('no_nota', 30)->unique();
            $table->dateTime('tanggal');
            $table->string('pembeli_nama', 100)->nullable();
            $table->string('pembeli_telepon', 30)->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('diskon', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('metode', 15)->default('tunai');
            $table->decimal('dibayar', 14, 2)->default(0);
            $table->decimal('kembalian', 14, 2)->default(0);
            $table->string('status', 10)->default('lunas'); // lunas | batal
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dibatalkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alasan_batal')->nullable();
            $table->timestamp('dibatalkan_at')->nullable();
            $table->timestamps();
            $table->index(['outlet_id', 'tanggal']);
        });

        Schema::create('penjualan_bebas_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('penjualan_bebas_id')->constrained('penjualan_bebas')->cascadeOnDelete();
            $table->foreignId('obat_id')->constrained('obats');
            $table->string('kode_obat', 30);
            $table->string('nama_obat', 150);
            $table->string('satuan', 20);
            $table->unsignedInteger('qty');
            $table->decimal('harga', 14, 2);
            $table->decimal('hpp', 14, 2)->default(0);
            $table->decimal('subtotal', 14, 2);
        });

        Schema::create('pesanan_internals', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->string('no_pesanan', 30)->unique();
            $table->foreignId('outlet_pemesan_id')->constrained('outlets');
            $table->foreignId('outlet_pemasok_id')->constrained('outlets');
            $table->date('tanggal');
            $table->string('status', 15)->default('diajukan'); // diajukan | disetujui | dikirim | diterima | ditolak | batal
            $table->decimal('markup_persen', 5, 2)->default(0);
            $table->text('catatan')->nullable();
            $table->string('alasan_tolak')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disetujui_at')->nullable();
            $table->foreignId('transfer_stok_id')->nullable()->constrained('transfer_stoks')->nullOnDelete();
            $table->timestamps();
            $table->index(['outlet_pemesan_id', 'status']);
            $table->index(['outlet_pemasok_id', 'status']);
        });

        Schema::create('pesanan_internal_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('pesanan_internal_id')->constrained('pesanan_internals')->cascadeOnDelete();
            $table->foreignId('obat_pemasok_id')->constrained('obats');
            $table->string('kode_obat', 30);
            $table->string('nama_obat', 150);
            $table->string('satuan', 20);
            $table->unsignedInteger('qty_minta');
            $table->unsignedInteger('qty_kirim')->nullable();
        });

        Schema::table('transfer_stok_items', function (Blueprint $table) {
            $table->decimal('hpp_asal', 14, 2)->nullable()->after('harga_beli');
        });

        if (! DB::table('akuns')->where('kode_sistem', 'pend_antar_outlet')->exists()) {
            DB::table('akuns')->insert([
                'uuid' => (string) Str::ulid(),
                'kode' => '4-1700',
                'nama' => 'Pendapatan Penjualan Antar-Outlet',
                'tipe' => 'pendapatan',
                'saldo_normal' => 'K',
                'kode_sistem' => 'pend_antar_outlet',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('akuns')->where('kode_sistem', 'pend_antar_outlet')->delete();
        Schema::table('transfer_stok_items', function (Blueprint $table) {
            $table->dropColumn('hpp_asal');
        });
        Schema::dropIfExists('pesanan_internal_items');
        Schema::dropIfExists('pesanan_internals');
        Schema::dropIfExists('penjualan_bebas_items');
        Schema::dropIfExists('penjualan_bebas');
    }
};
