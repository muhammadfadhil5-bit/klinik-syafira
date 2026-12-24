<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

/** Ruang / bangsal rawat inap dengan kelas & tarif kamar per hari. */
class Ruang extends Model
{
    use Concerns\PunyaIdSatuSehat;

    public function kolomIdSatuSehat(): string
    {
        return 'ss_location_id';
    }

    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'kode', 'nama', 'kelas', 'tarif_harian', 'is_active', 'ss_location_id'];
    protected $casts = ['is_active' => 'boolean', 'tarif_harian' => 'decimal:2'];

    public const KELAS = ['vip' => 'VIP', '1' => 'Kelas I', '2' => 'Kelas II', '3' => 'Kelas III', 'isolasi' => 'Isolasi'];

    public function beds() { return $this->hasMany(Bed::class)->orderBy('kode'); }
    public function scopeActive($q) { return $q->where('is_active', true); }
    public function kelasLabel(): string { return self::KELAS[$this->kelas] ?? $this->kelas; }
}
