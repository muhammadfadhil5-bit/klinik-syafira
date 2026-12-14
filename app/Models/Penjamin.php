<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Penjamin extends Model
{
    use HasGlobalId;

    protected $fillable = ['nama', 'jenis', 'kelompok_tarif_id', 'persen_tanggungan', 'plafon_kunjungan', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'persen_tanggungan' => 'decimal:2', 'plafon_kunjungan' => 'decimal:2'];

    public function kelompokTarif()
    {
        return $this->belongsTo(KelompokTarif::class);
    }

    public const JENIS = ['umum' => 'Umum', 'bpjs' => 'BPJS', 'asuransi' => 'Asuransi', 'perusahaan' => 'Perusahaan'];

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function isUmum(): bool
    {
        return $this->jenis === 'umum';
    }
}
