<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Penggajian extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'periode', 'status', 'tanggal_bayar', 'akun', 'total_bruto', 'total_potongan', 'total_netto', 'user_id'];
    protected $casts = ['tanggal_bayar' => 'date'];

    public function items() { return $this->hasMany(PenggajianItem::class); }

    public function periodeLabel(): string
    {
        return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $this->periode.'-01')->translatedFormat('F Y');
    }
}
