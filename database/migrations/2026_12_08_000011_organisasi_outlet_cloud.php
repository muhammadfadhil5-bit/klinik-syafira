<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Versi satu server cloud: Organisasi → Outlet → pengaturan per outlet.
 *  - tabel organisasis (profil manajemen/badan usaha)
 *  - outlet: profil layanan (pratama/utama, rawat inap), pengaturan operasional, kredensial integrasi (terenkripsi)
 *  - akses pengguna per outlet (pivot) menggantikan users.outlet_id
 *  - poli, dokter, obat (+stok), log BPJS/SATUSEHAT menjadi milik outlet
 */
return new class extends Migration
{
    private const MILIK_OUTLET = ['polis', 'dokters', 'obats', 'bpjs_logs', 'satusehat_logs'];

    public function up(): void
    {
        Schema::create('organisasis', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->string('nama');
            $t->string('nama_badan_hukum')->nullable();
            $t->string('npwp', 30)->nullable();
            $t->string('alamat')->nullable();
            $t->string('telepon', 30)->nullable();
            $t->string('email')->nullable();
            $t->string('penanggung_jawab')->nullable();
            $t->timestamps();
        });

        $s = DB::table('settings')->pluck('value', 'key');
        $orgId = DB::table('organisasis')->insertGetId([
            'uuid' => (string) Str::ulid(),
            'nama' => $s['nama_klinik'] ?? DB::table('outlets')->orderBy('id')->value('nama') ?? config('app.name'),
            'alamat' => $s['alamat_klinik'] ?? null, 'telepon' => $s['telepon_klinik'] ?? null, 'email' => $s['email_klinik'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('outlets', function (Blueprint $t) {
            $t->foreignId('organisasi_id')->nullable()->after('uuid')->constrained('organisasis');
            $t->string('jenis_klinik', 10)->default('pratama')->after('nama'); // pratama | utama
            $t->boolean('rawat_inap')->default(false)->after('jenis_klinik');
            $t->unsignedSmallInteger('kapasitas_tt')->nullable()->after('rawat_inap');
            $t->json('pengaturan')->nullable()->after('ss_org_id');   // setelan operasional (menimpa default organisasi)
            $t->text('kredensial')->nullable()->after('pengaturan'); // JSON terenkripsi: bpjs, satusehat
        });
        DB::table('outlets')->update(['organisasi_id' => $orgId]);

        Schema::create('outlet_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unique(['outlet_id', 'user_id']);
        });
        foreach (DB::table('users')->whereNotNull('outlet_id')->get(['id', 'outlet_id']) as $u) {
            DB::table('outlet_user')->insert(['outlet_id' => $u->outlet_id, 'user_id' => $u->id]);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('outlet_id'));

        $default = DB::table('outlets')->where('kode', strtoupper((string) config('klinik.outlet_kode', 'A')))->value('id')
            ?? DB::table('outlets')->orderBy('id')->value('id');
        foreach (self::MILIK_OUTLET as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->foreignId('outlet_id')->nullable()->after('id')->constrained('outlets'));
            if ($default) DB::table($tabel)->update(['outlet_id' => $default]);
        }

        // Kode poli & obat unik per outlet (outlet lain boleh memakai kode yang sama)
        Schema::table('polis', function (Blueprint $t) {
            $t->dropUnique(['kode']);
            $t->unique(['outlet_id', 'kode']);
        });
        Schema::table('obats', function (Blueprint $t) {
            $t->dropUnique(['kode']);
            $t->unique(['outlet_id', 'kode']);
        });
    }

    public function down(): void
    {
        Schema::table('obats', function (Blueprint $t) {
            $t->dropUnique(['outlet_id', 'kode']);
            $t->unique('kode');
        });
        Schema::table('polis', function (Blueprint $t) {
            $t->dropUnique(['outlet_id', 'kode']);
            $t->unique('kode');
        });
        foreach (self::MILIK_OUTLET as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->dropConstrainedForeignId('outlet_id'));
        }

        Schema::table('users', fn (Blueprint $t) => $t->foreignId('outlet_id')->nullable()->after('uuid')->constrained('outlets'));
        foreach (DB::table('outlet_user')->get() as $p) {
            DB::table('users')->where('id', $p->user_id)->whereNull('outlet_id')->update(['outlet_id' => $p->outlet_id]);
        }
        Schema::dropIfExists('outlet_user');

        Schema::table('outlets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('organisasi_id');
            $t->dropColumn(['jenis_klinik', 'rawat_inap', 'kapasitas_tt', 'pengaturan', 'kredensial']);
        });
        Schema::dropIfExists('organisasis');
    }
};
