<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pasien_alergis', function (Blueprint $table) {
            $table->id();
            $table->ulid('uuid')->unique();
            $table->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $table->string('kategori', 20);
            $table->string('sistem', 10);
            $table->string('kode', 20);
            $table->string('nama', 200);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ss_id', 64)->nullable();
            $table->timestamps();
            $table->unique(['pasien_id', 'kode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pasien_alergis');
    }
};
