<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Poli extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'kode', 'nama', 'warna', 'odontogram', 'imunisasi', 'kd_poli_bpjs', 'ss_location_id', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'odontogram' => 'boolean'];

    public function dokters() { return $this->hasMany(Dokter::class); }
    public function kunjungans() { return $this->hasMany(Kunjungan::class); }
    public function scopeActive($q) { return $q->where('is_active', true); }
}
