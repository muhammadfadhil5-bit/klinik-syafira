<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class PembayaranHutang extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'pembelian_id', 'tanggal', 'jumlah', 'akun', 'keterangan', 'user_id'];
    protected $casts = ['tanggal' => 'date', 'jumlah' => 'decimal:2'];

    public function pembelian() { return $this->belongsTo(Pembelian::class); }
}
