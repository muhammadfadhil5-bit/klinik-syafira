<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class RanapTagihan extends Model
{
    use HasGlobalId;

    protected $fillable = ['rawat_inap_id', 'tanggal', 'jenis', 'uraian', 'qty', 'harga', 'subtotal', 'obat_id', 'tindakan_id', 'dokter_id', 'user_id'];

    protected $casts = ['tanggal' => 'date', 'qty' => 'float', 'harga' => 'decimal:2', 'subtotal' => 'decimal:2'];

    public const JENIS = ['kamar' => 'Kamar', 'visite' => 'Visite dokter', 'tindakan' => 'Tindakan', 'obat' => 'Obat & BHP', 'lain' => 'Lain-lain'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function obat()
    {
        return $this->belongsTo(Obat::class);
    }

    public function tindakan()
    {
        return $this->belongsTo(Tindakan::class);
    }

    public function dokter()
    {
        return $this->belongsTo(Dokter::class);
    }
}
