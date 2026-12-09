<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Inventory, Purchasing, dan Rantai Pasok (SCM):
 *  - akun sistem transfer_persediaan (barang dalam perjalanan antar-outlet)
 *  - lead_time_hari & kontak pada supplier; retur_total pada pembelians
 *  - permintaan_belis (PR) + items
 *  - retur_pembelians + items
 *  - stok_opnames + items
 *  - transfer_stoks (antar-outlet) + items
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        if (! DB::table('akuns')->where('kode_sistem', 'transfer_persediaan')->exists()) {
            DB::table('akuns')->insert([
                'kode' => '1-1600',
                'nama' => 'Persediaan Dalam Perjalanan (Antar-Outlet)',
                'tipe' => 'aset',
                'saldo_normal' => 'D',
                'kode_sistem' => 'transfer_persediaan',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('kontak', 100)->nullable()->after('nama');
            $table->unsignedSmallInteger('lead_time_hari')->default(3)->after('termin_hari');
        });

        Schema::table('pembelians', function (Blueprint $table) {
            $table->decimal('retur_total', 15, 2)->default(0)->after('dibayar');
        });

        Schema::create('permintaan_belis', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->string('no_pr', 30)->unique();
            $table->date('tanggal');
            $table->date('dibutuhkan_tgl')->nullable();
            $table->string('prioritas', 15)->default('normal'); // normal | mendesak
            $table->string('status', 15)->default('diajukan'); // diajukan | disetujui | ditolak | dipesan
            $table->text('catatan')->nullable();
            $table->string('alasan_tolak', 255)->nullable();
            $table->foreignId('pembelian_id')->nullable()->constrained('pembelians')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disetujui_at')->nullable();
            $table->timestamps();
            $table->index(['outlet_id', 'status']);
        });

        Schema::create('permintaan_beli_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permintaan_beli_id')->constrained()->cascadeOnDelete();
            $table->foreignId('obat_id')->constrained();
            $table->unsignedInteger('qty');
            $table->decimal('estimasi_harga', 15, 2)->default(0);
            $table->string('catatan', 200)->nullable();
        });

        Schema::create('retur_pembelians', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->string('no_retur', 30)->unique();
            $table->foreignId('pembelian_id')->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->date('tanggal');
            $table->string('alasan', 255);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('ppn', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['outlet_id', 'tanggal']);
        });

        Schema::create('retur_pembelian_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retur_pembelian_id')->constrained()->cascadeOnDelete();
            $table->foreignId('obat_id')->constrained();
            $table->unsignedInteger('qty');
            $table->decimal('harga', 15, 2);
            $table->decimal('subtotal', 15, 2);
            $table->string('batch', 30)->nullable();
        });

        Schema::create('stok_opnames', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('outlet_id')->constrained('outlets');
            $table->string('no_opname', 30)->unique();
            $table->date('tanggal');
            $table->string('catatan', 500)->nullable();
            $table->unsignedInteger('total_item')->default(0);
            $table->unsignedInteger('item_selisih')->default(0);
            $table->decimal('nilai_selisih', 15, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['outlet_id', 'tanggal']);
        });

        Schema::create('stok_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stok_opname_id')->constrained()->cascadeOnDelete();
            $table->foreignId('obat_id')->constrained();
            $table->integer('stok_sistem');
            $table->integer('stok_fisik');
            $table->integer('selisih');
            $table->decimal('harga_beli', 15, 2);
            $table->decimal('nilai_selisih', 15, 2);
            $table->string('keterangan', 200)->nullable();
        });

        Schema::create('transfer_stoks', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->string('no_transfer', 30)->unique();
            $table->foreignId('outlet_asal_id')->constrained('outlets');
            $table->foreignId('outlet_tujuan_id')->constrained('outlets');
            $table->date('tanggal');
            $table->string('status', 15)->default('dikirim'); // dikirim | diterima | batal
            $table->text('catatan')->nullable();
            $table->foreignId('dikirim_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diterima_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diterima_at')->nullable();
            $table->timestamps();
            $table->index(['outlet_asal_id', 'status']);
            $table->index(['outlet_tujuan_id', 'status']);
        });

        Schema::create('transfer_stok_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_stok_id')->constrained()->cascadeOnDelete();
            $table->foreignId('obat_asal_id')->constrained('obats');
            $table->foreignId('obat_tujuan_id')->nullable()->constrained('obats')->nullOnDelete();
            $table->string('kode_obat', 30);
            $table->string('nama_obat', 150);
            $table->string('satuan', 20);
            $table->unsignedInteger('qty');
            $table->decimal('harga_beli', 15, 2);
            $table->decimal('subtotal', 15, 2);
            $table->date('expired_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach ([
            'transfer_stok_items',
            'transfer_stoks',
            'stok_opname_items',
            'stok_opnames',
            'retur_pembelian_items',
            'retur_pembelians',
            'permintaan_beli_items',
            'permintaan_belis',
        ] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('pembelians', fn (Blueprint $t) => $t->dropColumn('retur_total'));
        Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn(['kontak', 'lead_time_hari']));
        DB::table('akuns')->where('kode_sistem', 'transfer_persediaan')->delete();
    }
};
