<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            $table->boolean('odontogram')->default(false)->after('warna');
        });

        Schema::create('odontograms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kunjungan_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('pasien_id')->constrained()->cascadeOnDelete();
            $table->json('data'); // { "16": { "k": "rct", "s": { "O": "cof" } }, ... }
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odontograms');
        Schema::table('polis', fn (Blueprint $t) => $t->dropColumn('odontogram'));
    }
};
