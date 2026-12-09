<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PembelianItem extends Model
{
    public $timestamps = false;
    protected $fillable = ['pembelian_id', 'obat_id', 'qty', 'harga', 'subtotal', 'batch', 'expired_at'];
    protected $casts = ['expired_at' => 'date', 'harga' => 'decimal:2', 'subtotal' => 'decimal:2'];

    public function pembelian() { return $this->belongsTo(Pembelian::class); }
    public function obat() { return $this->belongsTo(Obat::class); }
}
