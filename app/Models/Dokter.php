<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Dokter extends Model
{
    use HasGlobalId, MilikOutlet;

    /** Hari pada jadwal mingguan yang tampil di halaman depan; kolomnya jadwal_{kunci}. */
    public const HARI = ['senin' => 'Senin', 'selasa' => 'Selasa', 'rabu' => 'Rabu', 'kamis' => 'Kamis', 'jumat' => 'Jumat', 'sabtu' => 'Sabtu', 'minggu' => 'Minggu', 'libur' => 'Libur Nasional'];

    protected $fillable = ['outlet_id', 'user_id', 'poli_id', 'nama', 'nik', 'ihs_number', 'sip', 'kd_dokter_bpjs', 'jam_praktek', 'jadwal_senin', 'jadwal_selasa', 'jadwal_rabu', 'jadwal_kamis', 'jadwal_jumat', 'jadwal_sabtu', 'jadwal_minggu', 'jadwal_libur', 'kuota_harian', 'spesialis', 'telepon', 'tarif_konsul', 'jasa_konsul_persen', 'jasa_tindakan_persen', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'tarif_konsul' => 'decimal:2'];

    public function poli()
    {
        return $this->belongsTo(Poli::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function feeTindakans()
    {
        return $this->hasMany(FeeDokterTindakan::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
