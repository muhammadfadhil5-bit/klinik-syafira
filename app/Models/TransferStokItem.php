<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferStokItem extends Model
{
    use HasGlobalId;

    public $timestamps = false;

    protected $fillable = [
        'transfer_stok_id',
        'obat_asal_id',
        'obat_tujuan_id',
        'kode_obat',
        'nama_obat',
        'satuan',
        'qty',
        'harga_beli',
        'hpp_asal',
        'subtotal',
        'expired_at',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'harga_beli' => 'decimal:2',
            'hpp_asal' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'expired_at' => 'date',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(TransferStok::class, 'transfer_stok_id');
    }

    public function obatAsal(): BelongsTo
    {
        return $this->belongsTo(Obat::class, 'obat_asal_id')->withoutGlobalScopes();
    }

    public function obatTujuan(): BelongsTo
    {
        return $this->belongsTo(Obat::class, 'obat_tujuan_id')->withoutGlobalScopes();
    }
}
