<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PermintaanBeliItem extends Model
{
    use HasGlobalId;

    public $timestamps = false;

    protected $fillable = ['permintaan_beli_id', 'obat_id', 'qty', 'estimasi_harga', 'catatan'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'estimasi_harga' => 'decimal:2'];
    }

    public function permintaanBeli(): BelongsTo
    {
        return $this->belongsTo(PermintaanBeli::class);
    }

    public function obat(): BelongsTo
    {
        return $this->belongsTo(Obat::class);
    }
}
