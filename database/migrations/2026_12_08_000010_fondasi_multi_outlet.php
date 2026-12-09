<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Fase 1 multi-outlet:
 *  - tabel outlets (identitas klinik per outlet) + outlet default dari pengaturan lama
 *  - kolom uuid (ULID) global di semua tabel yang kelak disinkronkan ke pusat
 *  - kolom outlet_id di data transaksi
 *  - nomor RM / registrasi / resep / invoice berawalan kode outlet (data lama ikut diubah)
 */
return new class extends Migration
{
    /** Tabel yang disinkronkan (perlu ID global). */
    public const SYNC = ['users', 'polis', 'dokters', 'penjamins', 'tindakans', 'obats', 'obat_mutasis', 'icd10s', 'vaksins',
        'pasiens', 'kunjungans', 'pemeriksaans', 'kunjungan_diagnosas', 'kunjungan_tindakans', 'reseps', 'resep_items',
        'pembayarans', 'odontograms', 'rujukans', 'imunisasis', 'rme_addendums', 'rme_akses'];

    /** Tabel yang dicap outlet pemiliknya. */
    public const MILIK_CABANG = ['users', 'pasiens', 'kunjungans', 'reseps', 'pembayarans', 'obat_mutasis', 'rme_akses'];

    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $t) {
            $t->id();
            $t->ulid('uuid')->unique();
            $t->string('kode', 5)->unique();      // awalan nomor RM dsb., mis. A
            $t->string('nama');
            $t->string('alamat')->nullable();
            $t->string('telepon', 30)->nullable();
            $t->string('email')->nullable();
            $t->string('kode_faskes_bpjs', 20)->nullable();
            $t->string('ss_org_id', 64)->nullable(); // Organization ID SATUSEHAT outlet
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // Outlet default = klinik yang sudah berjalan (identitas diambil dari pengaturan lama)
        $s = DB::table('settings')->pluck('value', 'key');
        $kode = strtoupper((string) config('klinik.outlet_kode', 'A')) ?: 'A';
        $outletId = DB::table('outlets')->insertGetId([
            'uuid' => (string) Str::ulid(), 'kode' => $kode,
            'nama' => $s['nama_klinik'] ?? config('app.name'), 'alamat' => $s['alamat_klinik'] ?? null,
            'telepon' => $s['telepon_klinik'] ?? null, 'email' => $s['email_klinik'] ?? null,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (self::SYNC as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->ulid('uuid')->nullable()->after('id'));
            DB::table($tabel)->whereNull('uuid')->orderBy('id')->chunkById(500, function ($rows) use ($tabel) {
                foreach ($rows as $r) DB::table($tabel)->where('id', $r->id)->update(['uuid' => (string) Str::ulid()]);
            });
            Schema::table($tabel, function (Blueprint $t) {
                $t->ulid('uuid')->nullable(false)->change();
                $t->unique('uuid');
            });
        }

        foreach (self::MILIK_CABANG as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->foreignId('outlet_id')->nullable()->after('uuid')->constrained('outlets'));
            // Pengguna lama dibiarkan null = berlaku di semua outlet
            if ($tabel !== 'users') DB::table($tabel)->update(['outlet_id' => $outletId]);
        }

        // Nomor antrean unik per outlet (pusat menampung data semua outlet)
        Schema::table('kunjungans', function (Blueprint $t) {
            $t->unique(['outlet_id', 'tanggal', 'poli_id', 'no_antrian']);
            $t->dropUnique(['tanggal', 'poli_id', 'no_antrian']);
        });

        // Nomor lama → berawalan kode outlet. Format lama tidak punya tanda "-".
        DB::table('pasiens')->where('no_rm', 'not like', '%-%')->update(['no_rm' => DB::raw("CONCAT('$kode-', no_rm)")]);
        foreach ([['kunjungans', 'no_registrasi', 'REG'], ['reseps', 'no_resep', 'RSP'], ['pembayarans', 'no_invoice', 'INV']] as [$tabel, $kolom, $awal]) {
            DB::table($tabel)->where($kolom, 'not like', "$awal-%")
                ->update([$kolom => DB::raw("CONCAT('$awal-$kode-', SUBSTRING($kolom, ".(strlen($awal) + 1).'))')]);
        }
    }

    public function down(): void
    {
        $kode = DB::table('outlets')->orderBy('id')->value('kode') ?? 'A';
        DB::table('pasiens')->where('no_rm', 'like', "$kode-%")->update(['no_rm' => DB::raw('SUBSTRING(no_rm, '.(strlen($kode) + 2).')')]);
        foreach ([['kunjungans', 'no_registrasi', 'REG'], ['reseps', 'no_resep', 'RSP'], ['pembayarans', 'no_invoice', 'INV']] as [$tabel, $kolom, $awal]) {
            DB::table($tabel)->where($kolom, 'like', "$awal-$kode-%")
                ->update([$kolom => DB::raw("CONCAT('$awal', SUBSTRING($kolom, ".(strlen("$awal-$kode-") + 1).'))')]);
        }

        Schema::table('kunjungans', function (Blueprint $t) {
            $t->unique(['tanggal', 'poli_id', 'no_antrian']);
            $t->dropUnique(['outlet_id', 'tanggal', 'poli_id', 'no_antrian']);
        });
        foreach (self::MILIK_CABANG as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->dropConstrainedForeignId('outlet_id'));
        }
        foreach (self::SYNC as $tabel) {
            Schema::table($tabel, function (Blueprint $t) {
                $t->dropUnique(['uuid']);
                $t->dropColumn('uuid');
            });
        }
        Schema::dropIfExists('outlets');
    }
};
