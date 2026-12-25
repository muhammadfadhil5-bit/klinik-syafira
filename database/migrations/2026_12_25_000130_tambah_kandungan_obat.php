<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('obats', function (Blueprint $table): void {
            $table->string('kandungan', 150)->nullable()->after('kategori');
            $table->string('dosis', 50)->nullable()->after('kandungan');
            $table->string('bentuk', 30)->nullable()->after('dosis');
        });
    }

    public function down(): void
    {
        Schema::table('obats', function (Blueprint $table): void {
            $table->dropColumn(['kandungan', 'dosis', 'bentuk']);
        });
    }
};
