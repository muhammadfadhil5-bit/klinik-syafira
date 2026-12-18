<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BpjsLog;
use App\Models\JurnalDetail;
use App\Models\ObatMutasi;
use App\Models\Outlet;
use App\Models\RmeAkses;
use App\Models\SatuSehatLog;
use App\Models\Setting;
use App\Models\SinkronAntrean;
use App\Models\SsrmeAkses;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Pencatat jejak audit. Kegagalan pencatatan tidak boleh menggagalkan transaksi pengguna, sehingga dibungkus rescue.
 */
class Audit
{
    /** Kolom yang tidak pernah disimpan ke log (rahasia / tidak bermakna). */
    private const DISEMBUNYIKAN = ['password', 'remember_token', 'kredensial', 'updated_at', 'created_at', 'hash'];

    /** Model yang tidak diaudit per baris: log itu sendiri, cache, dan tabel turunan bervolume tinggi. */
    private const DIABAIKAN = [AuditLog::class, RmeAkses::class, Setting::class, BpjsLog::class, SatuSehatLog::class, SsrmeAkses::class,
        JurnalDetail::class, ObatMutasi::class, SinkronAntrean::class];

    private static bool $nonaktif = false;

    /** @param  array<string, mixed>  $data */
    public static function catat(string $kategori, string $aksi, array $data = []): void
    {
        if (self::$nonaktif) {
            return;
        }
        rescue(function () use ($kategori, $aksi, $data): void {
            $user = $data['user'] ?? Auth::user();
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
            AuditLog::create([
                'outlet_id' => $data['outlet_id'] ?? self::outletId(),
                'user_id' => $user?->id,
                'user_nama' => $user ? mb_substr($user->name.' ('.$user->username.')', 0, 100) : ($data['user_nama'] ?? null),
                'kategori' => $kategori,
                'aksi' => $aksi,
                'objek_tipe' => $data['objek_tipe'] ?? null,
                'objek_id' => $data['objek_id'] ?? null,
                'keterangan' => isset($data['keterangan']) ? mb_substr($data['keterangan'], 0, 255) : null,
                'sebelum' => $data['sebelum'] ?? null,
                'sesudah' => $data['sesudah'] ?? null,
                'url' => $request ? mb_substr($request->method().' '.$request->path(), 0, 255) : 'console',
                'ip' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ]);
        }, report: false);
    }

    /** Dipanggil observer global untuk setiap model yang dibuat / diubah / dihapus. */
    public static function model(string $aksi, Model $model): void
    {
        if (self::$nonaktif || in_array($model::class, self::DIABAIKAN, true)) {
            return;
        }

        [$sebelum, $sesudah] = match ($aksi) {
            'dibuat' => [null, self::bersih($model->getAttributes())],
            'dihapus' => [self::bersih($model->getOriginal()), null],
            default => [self::bersih(array_intersect_key($model->getOriginal(), $model->getChanges())), self::bersih($model->getChanges())],
        };
        if ($aksi === 'diubah' && $sesudah === []) {
            return;
        }

        self::catat('data', $aksi, [
            'objek_tipe' => $model::class,
            'objek_id' => $model->getKey(),
            'sebelum' => $sebelum ?: null,
            'sesudah' => $sesudah ?: null,
            'outlet_id' => $model->getAttribute('outlet_id') ?? self::outletId(),
        ]);
    }

    /** Jalankan tanpa audit (seeder, migrasi data massal). */
    public static function tanpa(callable $fn): mixed
    {
        $lama = self::$nonaktif;
        self::$nonaktif = true;
        try {
            return $fn();
        } finally {
            self::$nonaktif = $lama;
        }
    }

    /** @param  array<string, mixed>  $atribut */
    private static function bersih(array $atribut): array
    {
        $hasil = [];
        foreach ($atribut as $k => $v) {
            if (in_array($k, self::DISEMBUNYIKAN, true)) {
                continue;
            }
            $hasil[$k] = is_string($v) && mb_strlen($v) > 500 ? mb_substr($v, 0, 500).'…' : $v;
        }

        return $hasil;
    }

    private static function outletId(): ?int
    {
        try {
            return Outlet::aktif()->id;
        } catch (Throwable) {
            return null;
        }
    }
}
