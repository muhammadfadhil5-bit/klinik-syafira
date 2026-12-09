<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RanapDeposit extends Model
{
    protected $fillable = ['rawat_inap_id', 'tanggal', 'jumlah', 'metode', 'user_id'];
    protected $casts = ['tanggal' => 'datetime', 'jumlah' => 'decimal:2'];

    public function user() { return $this->belongsTo(User::class); }
}
