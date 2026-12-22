<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Tabel anak Kepesertaan pasien (spec Kepesertaan T1). */
class PasienKontakDarurat extends Model
{
    use HasGlobalId;

    protected $table = 'pasien_kontak_darurats';

    protected $fillable = ['pasien_id','nama','jenis_kelamin','golongan_darah','alamat','rt','rw','kelurahan_kode','kode_pos','telepon','hp','hubungan'];
}
