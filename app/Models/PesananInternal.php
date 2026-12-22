<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pesanan obat outlet klinik ke outlet apotek dalam satu organisasi.
 * Alur: diajukan (klinik) → disetujui / ditolak (manajemen pusat) → dikirim (apotek, membuat transfer stok) → diterima (klinik).
 */
class PesananInternal extends Model
{
    use HasGlobalId;

    public const STATUS = [
        'diajukan' => ['Menunggu Persetujuan Pusat', 'amber'],
        'disetujui' => ['Disetujui · Siap Dikirim', 'sky'],
        'dikirim' => ['Dalam Pengiriman', 'violet'],
        'diterima' => ['Diterima', 'emerald'],
        'ditolak' => ['Ditolak', 'rose'],
        'batal' => ['Dibatalkan', 'slate'],
    ];

    protected $fillable = [
        'no_pesanan', 'outlet_pemesan_id', 'outlet_pemasok_id', 'tanggal', 'status', 'markup_persen', 'catatan',
        'alasan_tolak', 'user_id', 'disetujui_oleh', 'disetujui_at', 'transfer_stok_id',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'disetujui_at' => 'datetime', 'markup_persen' => 'decimal:2'];
    }

    public function pemesan(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_pemesan_id');
    }

    public function pemasok(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_pemasok_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PesananInternalItem::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(TransferStok::class, 'transfer_stok_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    /** Harga satuan ke outlet klinik: HPP apotek ditambah markup yang ditetapkan pusat. */
    public function hargaInternal(float $hpp): float
    {
        return round($hpp * (1 + (float) $this->markup_persen / 100), 2);
    }

    /** Estimasi nilai pesanan memakai HPP apotek saat ini. */
    public function estimasiTotal(): float
    {
        return (float) $this->items->sum(fn (PesananInternalItem $i): float => ($i->qty_kirim ?? $i->qty_minta) * $this->hargaInternal((float) $i->obatPemasok?->harga_beli));
    }
}
