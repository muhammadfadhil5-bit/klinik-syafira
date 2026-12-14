<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class AsetPenyusutan extends Model
{
    use HasGlobalId;

    protected $fillable = ['aset_id', 'periode', 'nilai', 'jurnal_id'];

    protected $casts = ['nilai' => 'decimal:2'];

    public function aset()
    {
        return $this->belongsTo(Aset::class);
    }
}
