<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Posisi terakhir penarikan data master dari pusat, per tabel (di server lokal outlet hibrid). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sinkron_kursors', function (Blueprint $t) {
            $t->id();
            $t->string('tabel', 64)->unique();
            $t->timestamp('kursor_at')->nullable();   // updated_at baris terakhir di pusat
            $t->unsignedBigInteger('kursor_id')->default(0); // id pusat baris terakhir (pemecah waktu yang sama)
            $t->unsignedInteger('diterapkan')->default(0);
            $t->unsignedInteger('dilewati')->default(0);
            $t->string('galat')->nullable();
            $t->timestamp('ditarik_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sinkron_kursors');
    }
};
