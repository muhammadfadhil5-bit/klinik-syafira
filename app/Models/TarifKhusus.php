<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Harga tetap satu tindakan / obat untuk satu kelompok tarif (menimpa persen kelompok). */
class TarifKhusus extends Model
{
    use HasGlobalId;

    protected $table = 'tarif_khusus';

    protected $fillable = ['kelompok_tarif_id', 'item_type', 'item_id', 'harga'];

    protected function casts(): array
    {
        return ['harga' => 'decimal:2'];
    }

    public const TIPE = ['tindakan' => Tindakan::class, 'obat' => Obat::class];

    public function kelompok()
    {
        return $this->belongsTo(KelompokTarif::class, 'kelompok_tarif_id');
    }

    /** Tindakan atau obat yang diberi harga khusus. Obat dibaca lintas outlet karena kelompok tarif berlaku untuk semua outlet. */
    public function item(): ?Model
    {
        return match ($this->item_type) {
            'tindakan' => Tindakan::find($this->item_id),
            'obat' => Obat::semuaOutlet()->find($this->item_id),
            default => null,
        };
    }
}
