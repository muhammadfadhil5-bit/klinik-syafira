<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Pemasok — dipakai bersama seluruh outlet (pengadaan dapat terpusat). */
class Supplier extends Model
{
    use HasGlobalId;

    protected $fillable = ['kode', 'nama', 'kontak', 'alamat', 'telepon', 'email', 'npwp', 'termin_hari', 'lead_time_hari', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'termin_hari' => 'integer', 'lead_time_hari' => 'integer'];

    public function pembelians() { return $this->hasMany(Pembelian::class); }
    public function returs() { return $this->hasMany(ReturPembelian::class); }
    public function scopeActive($q) { return $q->where('is_active', true); }
}
