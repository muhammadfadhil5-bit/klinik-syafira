<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat revisi resep, tindakan, tagihan, atau pembayaran oleh farmasi & kasir. */
class RevisiTransaksi extends Model
{
    use HasGlobalId, MilikOutlet;

    public const UPDATED_AT = null;

    public const BAGIAN = [
        'resep' => 'Revisi Resep',
        'tagihan' => 'Revisi Tagihan',
        'pembayaran' => 'Revisi Pembayaran',
        'ranap_order' => 'Revisi Order Rawat Inap',
    ];

    protected $fillable = [
        'outlet_id',
        'kunjungan_id',
        'rawat_inap_id',
        'bagian',
        'alasan',
        'sebelum',
        'sesudah',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'sebelum' => 'array',
            'sesudah' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function rawatInap(): BelongsTo
    {
        return $this->belongsTo(RawatInap::class);
    }

    public function bagianLabel(): string
    {
        return self::BAGIAN[$this->bagian] ?? ucfirst($this->bagian);
    }
}
