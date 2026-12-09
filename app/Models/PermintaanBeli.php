<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Permintaan pembelian (Purchase Request / PR) dari unit/gudang/farmasi ke purchasing. */
class PermintaanBeli extends Model
{
    use HasGlobalId, MilikOutlet;

    public const STATUS = [
        'diajukan' => ['Menunggu Persetujuan', 'amber'],
        'disetujui' => ['Disetujui', 'sky'],
        'dipesan' => ['Sudah Jadi PO', 'emerald'],
        'ditolak' => ['Ditolak', 'rose'],
    ];

    public const PRIORITAS = [
        'normal' => ['Normal', 'slate'],
        'mendesak' => ['Mendesak', 'rose'],
    ];

    protected $fillable = [
        'outlet_id',
        'no_pr',
        'tanggal',
        'dibutuhkan_tgl',
        'prioritas',
        'status',
        'catatan',
        'alasan_tolak',
        'pembelian_id',
        'user_id',
        'disetujui_oleh',
        'disetujui_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'dibutuhkan_tgl' => 'date',
            'disetujui_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PermintaanBeliItem::class);
    }

    public function pembelian(): BelongsTo
    {
        return $this->belongsTo(Pembelian::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    public function estimasiTotal(): float
    {
        return (float) $this->items->sum(fn (PermintaanBeliItem $i): float => (float) $i->qty * (float) $i->estimasi_harga);
    }
}
