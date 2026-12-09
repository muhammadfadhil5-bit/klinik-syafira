<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Penjamin extends Model
{
    use HasGlobalId;

    protected $fillable = ['nama', 'jenis', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public const JENIS = ['umum' => 'Umum', 'bpjs' => 'BPJS', 'asuransi' => 'Asuransi', 'perusahaan' => 'Perusahaan'];

    public function scopeActive($q) { return $q->where('is_active', true); }
    public function isUmum(): bool { return $this->jenis === 'umum'; }
}
