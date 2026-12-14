<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class PenggajianItem extends Model
{
    use HasGlobalId;

    public $timestamps = false;

    protected $fillable = ['penggajian_id', 'pegawai_id', 'gaji_pokok', 'tunjangan', 'jasa_medis', 'potongan_bpjs', 'pph21', 'netto'];

    public function pegawai()
    {
        return $this->belongsTo(Pegawai::class);
    }

    public function bruto(): float
    {
        return (float) $this->gaji_pokok + (float) $this->tunjangan + (float) $this->jasa_medis;
    }
}
