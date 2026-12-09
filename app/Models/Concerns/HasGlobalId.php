<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * ID global (ULID) di kolom `uuid`, untuk sinkronisasi antar-server.
 * Relasi lokal tetap memakai `id` auto-increment.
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
    }

    public static function findByUuid(string $uuid): ?static
    {
        return static::where('uuid', $uuid)->first();
    }
}
