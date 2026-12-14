<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Hibrid cloud tahap 1 (fondasi):
 *  - kolom uuid (ULID) di tabel yang belum punya, agar setiap baris punya ID global lintas server
 *  - antrean sinkron (outbox): perubahan data di server lokal outlet yang menunggu dikirim ke pusat
 *  - token koneksi server lokal outlet ke pusat (disimpan sebagai hash)
 */
return new class extends Migration
{
    private const TANPA_UUID = ['akuns', 'aset_penyusutans', 'audit_logs', 'fee_dokter_tindakans', 'fisio_sesis', 'jurnal_details',
        'order_penunjang_items', 'pembelian_items', 'penggajian_items', 'penunjang_parameters', 'permintaan_beli_items',
        'persalinan_bayis', 'persalinan_observasis', 'ranap_cppts', 'ranap_deposits', 'ranap_kamars', 'ranap_tagihans',
        'retur_pembelian_items', 'revisi_transaksis', 'stok_opname_items', 'transfer_stok_items', 'ambulans', 'tarif_khusus'];

    public function up(): void
    {
        // Aman dijalankan ulang: DDL MariaDB tidak ikut transaksi, sehingga migrasi yang terhenti di tengah bisa dilanjutkan
        foreach (self::TANPA_UUID as $tabel) {
            if (! Schema::hasColumn($tabel, 'uuid')) {
                Schema::table($tabel, fn (Blueprint $t) => $t->ulid('uuid')->nullable()->after('id'));
            }
            $this->isiUuid($tabel);
            Schema::table($tabel, fn (Blueprint $t) => $t->ulid('uuid')->nullable(false)->change());
            if (! Schema::hasIndex($tabel, ['uuid'], 'unique')) {
                Schema::table($tabel, fn (Blueprint $t) => $t->unique('uuid'));
            }
        }

        Schema::create('sinkron_antreans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->string('tabel', 64);
            $t->ulid('uuid');
            $t->string('aksi', 10);                       // simpan | hapus
            $t->timestamp('berubah_at');                  // waktu perubahan terakhir
            $t->timestamp('terkirim_at')->nullable();     // diisi setelah pusat menerima
            $t->unsignedSmallInteger('percobaan')->default(0);
            $t->string('galat')->nullable();
            $t->timestamps();
            $t->index(['terkirim_at', 'id']);
            $t->index(['tabel', 'uuid']);
        });

        Schema::table('outlets', function (Blueprint $t) {
            $t->string('sinkron_token', 64)->nullable()->after('kredensial'); // sha256 token koneksi server lokal
            $t->timestamp('sinkron_token_at')->nullable()->after('sinkron_token');
        });
    }

    /**
     * Isi uuid baris lama. Log audit dilindungi trigger anti-ubah; trigger dilepas hanya selama pengisian ID global
     * (isi log tidak berubah) dan selalu dipasang kembali.
     */
    private function isiUuid(string $tabel): void
    {
        $isi = fn () => DB::table($tabel)->whereNull('uuid')->orderBy('id')->chunkById(500, function ($rows) use ($tabel) {
            foreach ($rows as $r) {
                DB::table($tabel)->where('id', $r->id)->update(['uuid' => (string) Str::ulid()]);
            }
        });

        if ($tabel !== 'audit_logs' || ! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $isi();

            return;
        }
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
        try {
            $isi();
        } finally {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Log audit tidak dapat diubah'");
        }
    }

    public function down(): void
    {
        Schema::table('outlets', fn (Blueprint $t) => $t->dropColumn(['sinkron_token', 'sinkron_token_at']));
        Schema::dropIfExists('sinkron_antreans');
        foreach (self::TANPA_UUID as $tabel) {
            Schema::table($tabel, function (Blueprint $t) {
                $t->dropUnique(['uuid']);
                $t->dropColumn('uuid');
            });
        }
    }
};
