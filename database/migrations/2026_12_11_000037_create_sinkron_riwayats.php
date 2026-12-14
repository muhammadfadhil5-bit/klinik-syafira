<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemantauan hibrid cloud di pusat: kontak terakhir tiap server lokal outlet, jumlah antrean yang dilaporkannya,
 * dan riwayat pengiriman / pemulihan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $t) {
            $t->timestamp('sinkron_kontak_at')->nullable()->after('sinkron_token_at');   // permintaan terakhir dari server lokal
            $t->unsignedInteger('sinkron_tertunda')->nullable()->after('sinkron_kontak_at'); // antrean tertunda yang dilaporkan server lokal
            $t->timestamp('sinkron_terima_at')->nullable()->after('sinkron_tertunda');   // data terakhir diterima pusat
        });

        Schema::create('sinkron_riwayats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->string('arah', 10);                       // kirim | pulih
            $t->unsignedInteger('jumlah')->default(0);
            $t->unsignedInteger('diterima')->default(0);
            $t->unsignedInteger('gagal')->default(0);
            $t->string('galat')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sinkron_riwayats');
        Schema::table('outlets', fn (Blueprint $t) => $t->dropColumn(['sinkron_kontak_at', 'sinkron_tertunda', 'sinkron_terima_at']));
    }
};
