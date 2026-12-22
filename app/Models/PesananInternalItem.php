<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesananInternalItem extends Model
{
    use HasGlobalId;

    public $timestamps = false;

    protected $fillable = ['pesanan_internal_id', 'obat_pemasok_id', 'kode_obat', 'nama_obat', 'satuan', 'qty_minta', 'qty_kirim'];

    protected function casts(): array
    {
        return ['qty_minta' => 'integer', 'qty_kirim' => 'integer'];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(PesananInternal::class, 'pesanan_internal_id');
    }

    public function obatPemasok(): BelongsTo
    {
        return $this->belongsTo(Obat::class, 'obat_pemasok_id')->withoutGlobalScopes();
    }
}
