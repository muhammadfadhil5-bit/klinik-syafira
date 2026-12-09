<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Resep extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'no_resep', 'kunjungan_id', 'status', 'catatan', 'apoteker_id', 'diserahkan_at'];
    protected $casts = ['diserahkan_at' => 'datetime'];

    public function kunjungan() { return $this->belongsTo(Kunjungan::class); }
    public function items() { return $this->hasMany(ResepItem::class); }
    public function apoteker() { return $this->belongsTo(User::class, 'apoteker_id'); }
    public function getTotalAttribute() { return $this->items->sum('subtotal'); }
}
