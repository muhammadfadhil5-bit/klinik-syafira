<?php

namespace App\Models\Concerns;

use App\Services\Sinkron\AntreanSinkron;
use Illuminate\Support\Str;

/**
 * ID global (ULID) di kolom `uuid`, untuk sinkronisasi antar-server.
 * Relasi lokal tetap memakai `id` auto-increment.
 * Di server lokal outlet hibrid, setiap simpan / hapus dicatat ke antrean sinkron (lihat AntreanSinkron).
 */
trait HasGlobalId
{
    public static function bootHasGlobalId(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::ulid();
            }
        });

        static::saved(fn ($model) => AntreanSinkron::catat($model, 'simpan'));
        static::deleted(fn ($model) => AntreanSinkron::catat($model, 'hapus'));
    }

    public static function findByUuid(string $uuid): ?static
    {
        return static::where('uuid', $uuid)->first();
    }
}
