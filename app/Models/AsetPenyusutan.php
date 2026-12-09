<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AsetPenyusutan extends Model
{
    protected $fillable = ['aset_id', 'periode', 'nilai', 'jurnal_id'];
    protected $casts = ['nilai' => 'decimal:2'];

    public function aset() { return $this->belongsTo(Aset::class); }
}
