<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Jurnal extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'no_jurnal', 'tanggal', 'keterangan', 'sumber', 'referensi_type', 'referensi_id', 'user_id'];
    protected $casts = ['tanggal' => 'date'];

    public const SUMBER = ['manual' => 'Jurnal manual', 'kasir' => 'Kasir', 'persediaan' => 'Persediaan', 'pembelian' => 'Pembelian',
        'hutang' => 'Pembayaran hutang', 'piutang' => 'Pelunasan piutang', 'gaji' => 'Penggajian', 'aset' => 'Aset'];

    public function details() { return $this->hasMany(JurnalDetail::class); }
    public function referensi() { return $this->morphTo(); }
    public function user() { return $this->belongsTo(User::class); }

    public function total(): float { return (float) $this->details->sum('debit'); }
}
