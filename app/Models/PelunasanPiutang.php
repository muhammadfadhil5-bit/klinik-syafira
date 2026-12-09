<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

/** Penerimaan pembayaran klaim dari penjamin (asuransi, perusahaan, BPJS non-kapitasi). */
class PelunasanPiutang extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'penjamin_id', 'tanggal', 'jumlah', 'selisih', 'akun', 'no_bukti', 'keterangan', 'user_id'];
    protected $casts = ['tanggal' => 'date', 'jumlah' => 'decimal:2', 'selisih' => 'decimal:2'];

    public function penjamin() { return $this->belongsTo(Penjamin::class); }
    public function user() { return $this->belongsTo(User::class); }
}
