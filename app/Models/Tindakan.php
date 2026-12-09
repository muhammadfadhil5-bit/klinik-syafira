<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Tindakan extends Model
{
    use HasGlobalId;

    protected $fillable = ['kode', 'nama', 'kategori', 'icd9_kode', 'tarif', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'tarif' => 'decimal:2'];

    public function scopeActive($q) { return $q->where('is_active', true); }
}
