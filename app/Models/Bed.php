<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Bed extends Model
{
    use Concerns\PunyaIdSatuSehat;

    public function kolomIdSatuSehat(): string
    {
        return 'ss_location_id';
    }

    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'ruang_id', 'kode', 'status', 'ss_location_id'];

    public const STATUS = ['kosong' => ['Kosong', 'emerald'], 'terisi' => ['Terisi', 'rose'], 'dibersihkan' => ['Dibersihkan', 'amber'], 'rusak' => ['Rusak', 'slate']];

    public function ruang() { return $this->belongsTo(Ruang::class); }
    public function rawatInapAktif() { return $this->hasOne(RawatInap::class)->where('status', 'dirawat'); }

    public function label(): string { return $this->ruang->nama.' · '.$this->kode; }
}
