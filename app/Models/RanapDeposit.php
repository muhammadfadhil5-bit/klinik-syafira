<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class RanapDeposit extends Model
{
    use HasGlobalId;

    protected $fillable = ['rawat_inap_id', 'tanggal', 'jumlah', 'metode', 'user_id'];

    protected $casts = ['tanggal' => 'datetime', 'jumlah' => 'decimal:2'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
