<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenjualanBebasItem extends Model
{
    use HasGlobalId;

    public $timestamps = false;

    protected $fillable = ['penjualan_bebas_id', 'obat_id', 'kode_obat', 'nama_obat', 'satuan', 'qty', 'harga', 'hpp', 'subtotal'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'harga' => 'decimal:2', 'hpp' => 'decimal:2', 'subtotal' => 'decimal:2'];
    }

    public function penjualan(): BelongsTo
    {
        return $this->belongsTo(PenjualanBebas::class, 'penjualan_bebas_id');
    }

    public function obat(): BelongsTo
    {
        return $this->belongsTo(Obat::class)->withoutGlobalScopes();
    }
}
