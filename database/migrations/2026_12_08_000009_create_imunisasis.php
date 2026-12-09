<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', fn (Blueprint $t) => $t->boolean('imunisasi')->default(false)->after('odontogram'));

        Schema::create('vaksins', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 20)->unique();
            $t->string('nama');
            $t->string('antigen', 10)->index();      // kunci jadwal: HB0, BCG, POLIO, DPT, PCV, ROTA, IPV, MR, TT, LAIN
            $t->string('kfa_kode', 20)->nullable();  // kode KFA untuk SATUSEHAT
            $t->string('rute', 5)->default('IM');    // IM, SC, ID, PO
            $t->decimal('dosis_ml', 5, 2)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('imunisasis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kunjungan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $t->foreignId('vaksin_id')->constrained();
            $t->unsignedTinyInteger('dosis_ke');
            $t->string('program', 15)->default('rutin'); // rutin, lanjutan, bias, catch_up, pilihan
            $t->string('no_batch', 30);
            $t->date('kedaluwarsa')->nullable();
            $t->string('rute', 5);
            $t->string('lokasi', 5)->nullable();          // LA, RA, LT, RT, MO
            $t->text('catatan')->nullable();             // termasuk KIPI
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['pasien_id', 'vaksin_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imunisasis');
        Schema::dropIfExists('vaksins');
        Schema::table('polis', fn (Blueprint $t) => $t->dropColumn('imunisasi'));
    }
};
