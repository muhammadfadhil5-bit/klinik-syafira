<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dokumen stok opname (penyesuaian stok fisik vs sistem beserta nilai selisih). */
class StokOpname extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = [
        'outlet_id',
        'no_opname',
        'tanggal',
        'catatan',
        'total_item',
        'item_selisih',
        'nilai_selisih',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'total_item' => 'integer',
            'item_selisih' => 'integer',
            'nilai_selisih' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StokOpnameItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
