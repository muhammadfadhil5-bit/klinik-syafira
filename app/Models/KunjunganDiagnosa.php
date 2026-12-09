<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class KunjunganDiagnosa extends Model
{
    use HasGlobalId;

    protected $fillable = ['kunjungan_id', 'icd10_id', 'jenis'];

    public function icd10() { return $this->belongsTo(Icd10::class); }
}
