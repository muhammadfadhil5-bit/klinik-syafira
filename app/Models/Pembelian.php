<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

/** Pesanan pembelian (PO) obat/BHP ke supplier; saat diterima menjadi hutang usaha. */
class Pembelian extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'no_po', 'supplier_id', 'tanggal', 'status', 'subtotal', 'diskon', 'ppn_persen', 'ppn', 'total', 'dibayar', 'retur_total',
        'jatuh_tempo', 'no_faktur', 'tanggal_terima', 'catatan', 'user_id', 'disetujui_oleh', 'diterima_oleh'];

    protected $casts = ['tanggal' => 'date', 'jatuh_tempo' => 'date', 'tanggal_terima' => 'date',
        'subtotal' => 'decimal:2', 'diskon' => 'decimal:2', 'ppn' => 'decimal:2', 'total' => 'decimal:2', 'dibayar' => 'decimal:2', 'retur_total' => 'decimal:2'];

    public const STATUS = ['dipesan' => ['Dipesan', 'sky'], 'diterima' => ['Diterima', 'emerald'], 'batal' => ['Batal', 'slate']];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items()
    {
        return $this->hasMany(PembelianItem::class);
    }

    public function pembayarans()
    {
        return $this->hasMany(PembayaranHutang::class);
    }

    public function returs()
    {
        return $this->hasMany(ReturPembelian::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function penerima()
    {
        return $this->belongsTo(User::class, 'diterima_oleh');
    }

    public function sisa(): float
    {
        return max(0, (float) $this->total - (float) $this->dibayar - (float) ($this->retur_total ?? 0));
    }

    /** Pengali harga item setelah diskon header PO (diskon dibagi proporsional ke semua item). */
    public function faktorNetto(): float
    {
        $subtotal = (float) $this->subtotal;

        return $subtotal > 0 ? max(0, ($subtotal - (float) $this->diskon) / $subtotal) : 1.0;
    }

    public function lunas(): bool
    {
        return $this->status === 'diterima' && $this->sisa() <= 0.009;
    }

    /** Hitung ulang subtotal, PPN, total dari item. */
    public function hitung(): void
    {
        $this->subtotal = $this->items->sum(fn ($i) => (float) $i->subtotal);
        $dpp = max(0, (float) $this->subtotal - (float) $this->diskon);
        $this->ppn = round($dpp * (float) $this->ppn_persen / 100, 2);
        $this->total = $dpp + (float) $this->ppn;
    }
}
