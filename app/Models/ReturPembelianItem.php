<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturPembelianItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['retur_pembelian_id', 'obat_id', 'qty', 'harga', 'subtotal', 'batch'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'harga' => 'decimal:2', 'subtotal' => 'decimal:2'];
    }

    public function returPembelian(): BelongsTo
    {
        return $this->belongsTo(ReturPembelian::class);
    }

    public function obat(): BelongsTo
    {
        return $this->belongsTo(Obat::class);
    }
}
