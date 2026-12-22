<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Tabel anak Kepesertaan pasien (spec Kepesertaan T1). */
class PasienDokumen extends Model
{
    use HasGlobalId;

    protected $table = 'pasien_dokumens';

    protected $fillable = ['pasien_id','jenis','path','dibuat_oleh'];
}
