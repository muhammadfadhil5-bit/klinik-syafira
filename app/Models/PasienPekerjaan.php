<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Tabel anak Kepesertaan pasien (spec Kepesertaan T1). */
class PasienPekerjaan extends Model
{
    use HasGlobalId;

    protected $table = 'pasien_pekerjaans';

    protected $fillable = ['pasien_id','pemberi_kerja','alamat','telepon','email','nomor_karyawan','departemen','posisi','lokasi_kerja'];
}
