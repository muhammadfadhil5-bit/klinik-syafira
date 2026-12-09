<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class ObatMutasi extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'obat_id', 'jenis', 'qty', 'stok_akhir', 'keterangan', 'referensi', 'user_id'];

    public function obat() { return $this->belongsTo(Obat::class); }
    public function user() { return $this->belongsTo(User::class); }
}
