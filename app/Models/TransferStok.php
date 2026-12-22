<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Transfer stok obat/BHP antar-outlet dalam satu organisasi. */
class TransferStok extends Model
{
    use HasGlobalId;

    public const STATUS = [
        'dikirim' => ['Dalam Pengiriman', 'sky'],
        'diterima' => ['Diterima', 'emerald'],
        'batal' => ['Dibatalkan', 'slate'],
    ];

    protected $fillable = [
        'no_transfer',
        'outlet_asal_id',
        'outlet_tujuan_id',
        'tanggal',
        'status',
        'catatan',
        'dikirim_oleh',
        'diterima_oleh',
        'diterima_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'diterima_at' => 'datetime',
        ];
    }

    public function outletAsal(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_asal_id');
    }

    public function outletTujuan(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_tujuan_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransferStokItem::class);
    }

    public function pengirim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikirim_oleh');
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterima_oleh');
    }

    public function totalNilai(): float
    {
        return (float) $this->items->sum('subtotal');
    }

    /** Nilai HPP di outlet pengirim. Sama dengan totalNilai() kecuali transfer dari pesanan apotek bermarkup. */
    public function totalHppAsal(): float
    {
        return round((float) $this->items->sum(fn (TransferStokItem $i): float => $i->qty * (float) ($i->hpp_asal ?? $i->harga_beli)), 2);
    }

    public function pesanan(): HasOne
    {
        return $this->hasOne(PesananInternal::class);
    }
}
