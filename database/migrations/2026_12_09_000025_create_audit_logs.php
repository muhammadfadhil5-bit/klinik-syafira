<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak audit seluruh aktivitas pengguna (append-only): login/logout, perubahan data (sebelum/sesudah), dan
 * setiap request yang mengubah data. Trigger database menolak UPDATE/DELETE agar log tidak dapat dimanipulasi
 * dari aplikasi maupun SQL biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('user_nama', 100)->nullable();       // disalin agar tetap terbaca walau akun dihapus
            $table->string('kategori', 20)->index();            // auth | data | request | sistem
            $table->string('aksi', 40)->index();                // login, login_gagal, logout, dibuat, diubah, dihapus, POST, ...
            $table->string('objek_tipe', 60)->nullable()->index();
            $table->unsignedBigInteger('objek_id')->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->json('sebelum')->nullable();
            $table->json('sesudah')->nullable();
            $table->string('url', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['objek_tipe', 'objek_id']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Log audit tidak dapat diubah'");
            DB::unprepared("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Log audit tidak dapat dihapus'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_delete');
        }
        Schema::dropIfExists('audit_logs');
    }
};
