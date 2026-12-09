<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Pegawai extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'nip', 'nama', 'jabatan', 'unit', 'status', 'user_id', 'dokter_id', 'tgl_masuk', 'gaji_pokok', 'tunjangan',
        'no_str', 'str_berlaku', 'sip_berlaku', 'npwp', 'telepon', 'rekening', 'is_active'];
    protected $casts = ['tgl_masuk' => 'date', 'str_berlaku' => 'date', 'sip_berlaku' => 'date', 'is_active' => 'boolean',
        'gaji_pokok' => 'decimal:2', 'tunjangan' => 'decimal:2'];

    public const STATUS = ['tetap' => 'Pegawai tetap', 'kontrak' => 'Kontrak', 'mitra' => 'Mitra (jasa medis saja)'];

    public function user() { return $this->belongsTo(User::class); }
    public function dokter() { return $this->belongsTo(Dokter::class); }
    public function scopeActive($q) { return $q->where('is_active', true); }

    /** Peringatan izin praktik (STR/SIP) yang kedaluwarsa atau berakhir ≤ 90 hari. */
    public function peringatanIzin(): array
    {
        $out = [];
        foreach (['str_berlaku' => 'STR', 'sip_berlaku' => 'SIP'] as $f => $l) {
            if ($this->$f && $this->$f->lte(today()->addDays(90))) {
                $out[] = $this->$f->isPast() ? "$l kedaluwarsa" : "$l berakhir ".$this->$f->translatedFormat('d M Y');
            }
        }
        return $out;
    }
}
