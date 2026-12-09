<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Vaksin extends Model
{
    use HasGlobalId;

    protected $fillable = ['kode', 'nama', 'antigen', 'kfa_kode', 'rute', 'dosis_ml', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'dosis_ml' => 'float'];

    public const ANTIGEN = [
        'HB0' => 'Hepatitis B (HB-0)', 'BCG' => 'BCG', 'POLIO' => 'Polio tetes (bOPV)', 'DPT' => 'DPT-HB-Hib',
        'PCV' => 'PCV', 'ROTA' => 'Rotavirus', 'IPV' => 'Polio suntik (IPV)', 'MR' => 'Campak-Rubela (MR)',
        'TT' => 'Td / TT', 'HPV' => 'HPV', 'LAIN' => 'Lainnya',
    ];

    public function scopeActive($q) { return $q->where('is_active', true); }
}
