<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Penjualan bebas (POS) apotek: pembeli umum tanpa resep, dibayar langsung di kasir apotek. */
class PenjualanBebas extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $table = 'penjualan_bebas';

    public const METODE = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'debit' => 'Kartu Debit', 'transfer' => 'Transfer'];

    public const STATUS = [
        'lunas' => ['Lunas', 'emerald'],
        'batal' => ['Dibatalkan', 'rose'],
    ];

    protected $fillable = [
        'outlet_id', 'no_nota', 'tanggal', 'pembeli_nama', 'pembeli_telepon', 'subtotal', 'diskon', 'total',
        'metode', 'dibayar', 'kembalian', 'status', 'user_id', 'dibatalkan_oleh', 'alasan_batal', 'dibatalkan_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'datetime',
            'dibatalkan_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'diskon' => 'decimal:2',
            'total' => 'decimal:2',
            'dibayar' => 'decimal:2',
            'kembalian' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PenjualanBebasItem::class);
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pembatal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibatalkan_oleh');
    }

    /** Total HPP barang terjual (untuk laporan laba kotor). */
    public function totalHpp(): float
    {
        return (float) $this->items->sum(fn (PenjualanBebasItem $i): float => $i->qty * (float) $i->hpp);
    }

    /** Pembatalan hanya di hari yang sama dan selama belum dibatalkan. */
    public function bolehDibatalkan(): bool
    {
        return $this->status === 'lunas' && $this->tanggal->isToday();
    }
}
