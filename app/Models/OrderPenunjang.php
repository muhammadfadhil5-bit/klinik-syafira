<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

/**
 * Order pemeriksaan penunjang (laboratorium / radiologi) dari dokter untuk satu kunjungan.
 * Item ber-tarif sesuai penjamin & poli kunjungan dan masuk ke tagihan kasir sebagai biaya tindakan.
 */
class OrderPenunjang extends Model
{
    use HasGlobalId, MilikOutlet;

    public const JENIS = ['lab' => 'Laboratorium', 'rad' => 'Radiologi'];

    /** Layanan outlet yang harus aktif untuk tiap jenis. */
    public const LAYANAN = ['lab' => 'laboratorium', 'rad' => 'radiologi'];

    public const STATUS = [
        'diminta' => ['Diminta', 'amber'],
        'diproses' => ['Diproses', 'sky'],
        'selesai' => ['Selesai', 'emerald'],
        'batal' => ['Dibatalkan', 'slate'],
    ];

    protected $fillable = ['outlet_id', 'kunjungan_id', 'jenis', 'no_order', 'status', 'cito', 'catatan_klinis', 'dokter_id', 'diminta_oleh',
        'diproses_at', 'diproses_oleh', 'selesai_at', 'divalidasi_oleh', 'kesimpulan', 'alasan_batal', 'ss_resources'];

    protected function casts(): array
    {
        return ['cito' => 'boolean', 'ss_resources' => 'array', 'diproses_at' => 'datetime', 'selesai_at' => 'datetime'];
    }

    public function kunjungan()
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function items()
    {
        return $this->hasMany(OrderPenunjangItem::class);
    }

    public function dokter()
    {
        return $this->belongsTo(Dokter::class);
    }

    public function peminta()
    {
        return $this->belongsTo(User::class, 'diminta_oleh');
    }

    public function pemroses()
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    public function validator()
    {
        return $this->belongsTo(User::class, 'divalidasi_oleh');
    }

    public function scopeJenis($q, string $jenis)
    {
        return $q->where('jenis', $jenis);
    }

    /** Order yang ditagihkan (selain yang dibatalkan). */
    public function scopeDitagih($q)
    {
        return $q->where('status', '!=', 'batal');
    }

    public function jenisLabel(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }

    public function total(): float
    {
        return (float) $this->items->sum('tarif');
    }

    public function bisaDiubahDokter(): bool
    {
        return $this->status === 'diminta';
    }

    public static function nomorBaru(string $jenis): string
    {
        $awalan = Outlet::aktif()->awalan(strtoupper($jenis)).now()->format('ymd');
        $urut = static::semuaOutlet()->where('no_order', 'like', $awalan.'%')->lockForUpdate()->count() + 1;

        return $awalan.str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
    }
}
