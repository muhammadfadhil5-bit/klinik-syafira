<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class RanapKamar extends Model
{
    use HasGlobalId;

    public $timestamps = false;

    protected $fillable = ['rawat_inap_id', 'bed_id', 'kelas', 'tarif_harian', 'mulai', 'selesai', 'alasan'];

    protected $casts = ['mulai' => 'datetime', 'selesai' => 'datetime', 'tarif_harian' => 'decimal:2'];

    public function bed()
    {
        return $this->belongsTo(Bed::class);
    }
}
