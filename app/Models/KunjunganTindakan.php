<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class KunjunganTindakan extends Model
{
    use HasGlobalId;

    protected $fillable = ['kunjungan_id', 'tindakan_id', 'qty', 'tarif', 'subtotal'];

    public function tindakan() { return $this->belongsTo(Tindakan::class); }
}
