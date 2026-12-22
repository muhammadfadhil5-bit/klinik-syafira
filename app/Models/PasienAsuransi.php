<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Tabel anak Kepesertaan pasien (spec Kepesertaan T1). */
class PasienAsuransi extends Model
{
    use HasGlobalId;

    protected $table = 'pasien_asuransis';

    protected $fillable = ['pasien_id','penjamin_id','no_kartu','utama'];
}
