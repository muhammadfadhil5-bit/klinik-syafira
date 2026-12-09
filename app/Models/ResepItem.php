<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class ResepItem extends Model
{
    use HasGlobalId;

    protected $fillable = ['resep_id', 'obat_id', 'qty', 'aturan_pakai', 'harga', 'subtotal'];

    public function obat() { return $this->belongsTo(Obat::class); }
}
