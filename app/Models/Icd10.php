<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Icd10 extends Model
{
    use HasGlobalId;

    protected $table = 'icd10s';
    protected $fillable = ['kode', 'nama', 'nama_resmi', 'non_spesialis'];
    protected $casts = ['non_spesialis' => 'boolean'];

    /** Nama untuk SATUSEHAT ("ICD-10 Code Description"); memakai `nama` bila belum ada nama resmi. */
    public function namaResmi(): string
    {
        return $this->nama_resmi ?: $this->nama;
    }
}
