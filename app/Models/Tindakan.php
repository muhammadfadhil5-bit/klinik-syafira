<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Tindakan extends Model
{
    use HasGlobalId;

    public const PENUNJANG = ['lab' => 'Laboratorium', 'rad' => 'Radiologi'];

    /** Kategori tindakan yang berupa paket medical check-up (isi paket: item lab/radiologi di mcu_paket_items). */
    public const PAKET_MCU = 'Paket MCU';

    protected $fillable = ['kode', 'nama', 'kategori', 'jenis_penunjang', 'icd9_kode', 'loinc', 'spesimen', 'tarif', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'tarif' => 'decimal:2'];

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** Tindakan biasa (bukan item pemeriksaan lab/radiologi yang dipesan lewat order penunjang). */
    public function scopeBukanPenunjang($q)
    {
        return $q->whereNull('jenis_penunjang');
    }

    public function scopePenunjang($q, string $jenis)
    {
        return $q->where('jenis_penunjang', $jenis);
    }

    /** Parameter hasil laboratorium (satuan & nilai rujukan). */
    public function parameters()
    {
        return $this->hasMany(PenunjangParameter::class)->orderBy('urutan')->orderBy('id');
    }

    /** Item lab/radiologi yang termasuk dalam paket MCU ini. */
    public function paketItems()
    {
        return $this->belongsToMany(Tindakan::class, 'mcu_paket_items', 'paket_id', 'tindakan_id');
    }

    public function scopePaketMcu($q)
    {
        return $q->where('kategori', self::PAKET_MCU);
    }
}
