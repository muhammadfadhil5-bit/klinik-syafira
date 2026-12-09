<?php

namespace App\Models\Concerns;

use App\Models\Outlet;
use Illuminate\Database\Eloquent\Builder;

/**
 * Data milik satu outlet. Versi satu server cloud:
 *  - otomatis dicap outlet aktif saat dibuat
 *  - global scope: query hanya melihat data outlet aktif (gunakan withoutGlobalScope('outlet') untuk lintas outlet)
 */
trait MilikOutlet
{
    public static function bootMilikOutlet(): void
    {
        static::creating(function ($model) {
            if (empty($model->outlet_id)) {
                $model->outlet_id = Outlet::aktif()->id;
            }
        });

        static::addGlobalScope('outlet', function (Builder $q) {
            $q->where($q->getModel()->qualifyColumn('outlet_id'), Outlet::aktif()->id);
        });
    }

    public function outlet() { return $this->belongsTo(Outlet::class); }

    /** Query lintas seluruh outlet (laporan organisasi, migrasi data). */
    public static function semuaOutlet(): Builder
    {
        return static::withoutGlobalScope('outlet');
    }
}
