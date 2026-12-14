<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Alergi berkode untuk SATUSEHAT: obat memakai KFA, selain obat memakai SNOMED CT. */
class PasienAlergi extends Model
{
    use HasGlobalId;

    public const KATEGORI = ['food' => 'Makanan', 'medication' => 'Obat / vaksin', 'environment' => 'Lingkungan', 'biologic' => 'Biologis'];

    protected $fillable = ['pasien_id', 'kategori', 'sistem', 'kode', 'nama', 'user_id', 'ss_id'];
}
