<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu unit armada ambulans milik outlet. */
class Ambulans extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $table = 'ambulans';

    public const JENIS = ['transport' => 'Transport', 'gawat_darurat' => 'Gawat darurat', 'jenazah' => 'Jenazah'];

    /** [label, warna badge] */
    public const STATUS = ['siap' => ['Siap', 'emerald'], 'bertugas' => ['Bertugas', 'amber'], 'servis' => ['Servis', 'slate']];

    protected $fillable = ['outlet_id', 'kode', 'nopol', 'jenis', 'status', 'odometer', 'keterangan', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function tugas(): HasMany
    {
        return $this->hasMany(AmbulansTugas::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function label(): string
    {
        return $this->kode.' · '.$this->nopol;
    }
}
