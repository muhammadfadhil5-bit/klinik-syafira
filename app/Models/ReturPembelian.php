<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Retur pembelian barang ke supplier (mengurangi stok & hutang usaha). */
class ReturPembelian extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = [
        'outlet_id',
        'no_retur',
        'pembelian_id',
        'supplier_id',
        'tanggal',
        'alasan',
        'subtotal',
        'ppn',
        'total',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'subtotal' => 'decimal:2',
            'ppn' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function pembelian(): BelongsTo
    {
        return $this->belongsTo(Pembelian::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturPembelianItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
