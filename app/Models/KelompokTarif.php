<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/**
 * Kelompok tarif: klasifikasi penjamin yang berbagi satu daftar harga (mis. "Asuransi Kelas A", "Corporate").
 * Harga = tarif khusus per item bila ada, selain itu tarif umum ± persen kelompok.
 */
class KelompokTarif extends Model
{
    use HasGlobalId;

    protected $fillable = ['kode', 'nama', 'persen_tindakan', 'persen_obat', 'persen_konsul', 'keterangan', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'persen_tindakan' => 'decimal:2', 'persen_obat' => 'decimal:2', 'persen_konsul' => 'decimal:2'];
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function penjamins()
    {
        return $this->hasMany(Penjamin::class);
    }

    public function tarifKhusus()
    {
        return $this->hasMany(TarifKhusus::class);
    }
}
