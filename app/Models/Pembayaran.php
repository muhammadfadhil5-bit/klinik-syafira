<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Pembayaran extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'no_invoice', 'kunjungan_id', 'biaya_konsul', 'biaya_tindakan', 'biaya_obat', 'biaya_admin', 'diskon',
        'total', 'ditanggung_penjamin', 'bayar', 'kembali', 'metode', 'kasir_id'];

    public const METODE = ['tunai' => 'Tunai', 'debit' => 'Kartu Debit', 'qris' => 'QRIS', 'transfer' => 'Transfer', 'penjamin' => 'Ditanggung Penjamin'];

    public function kunjungan() { return $this->belongsTo(Kunjungan::class); }
    public function kasir() { return $this->belongsTo(User::class, 'kasir_id'); }
}
