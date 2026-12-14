<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Satu pemeriksaan dalam order penunjang beserta tarif & hasilnya. */
class OrderPenunjangItem extends Model
{
    use HasGlobalId;

    protected $fillable = ['order_penunjang_id', 'tindakan_id', 'tarif', 'hasil', 'lampiran_path'];

    protected function casts(): array
    {
        return ['tarif' => 'decimal:2', 'hasil' => 'array'];
    }

    public function order()
    {
        return $this->belongsTo(OrderPenunjang::class, 'order_penunjang_id');
    }

    public function tindakan()
    {
        return $this->belongsTo(Tindakan::class);
    }

    /** Ada nilai hasil lab di luar rujukan. */
    public function abnormal(): bool
    {
        return collect($this->hasil['parameter'] ?? [])->contains(fn ($p) => ! empty($p['flag']));
    }
}
