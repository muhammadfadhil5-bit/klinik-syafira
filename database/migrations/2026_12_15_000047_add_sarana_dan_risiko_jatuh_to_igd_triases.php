<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Isian IGD yang diminta SATUSEHAT (Playbook IGD bab 3 dan 5): sarana transportasi kedatangan, surat pengantar rujukan, kajian risiko jatuh.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('igd_triases', function (Blueprint $t) {
            $t->string('sarana', 10)->nullable()->after('cara_datang');
            $t->string('sarana_ket', 100)->nullable()->after('sarana');
            $t->boolean('surat_rujukan')->nullable()->after('rujukan_dari');
            $t->string('skala_jatuh', 15)->nullable()->after('nyeri');
            $t->unsignedSmallInteger('skor_jatuh')->nullable()->after('skala_jatuh');
            $t->json('item_jatuh')->nullable()->after('skor_jatuh');
        });
    }

    public function down(): void
    {
        Schema::table('igd_triases', function (Blueprint $t) {
            $t->dropColumn(['sarana', 'sarana_ket', 'surat_rujukan', 'skala_jatuh', 'skor_jatuh', 'item_jatuh']);
        });
    }
};
