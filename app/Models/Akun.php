<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Bagan akun (COA) — berlaku untuk seluruh organisasi agar laporan dapat dikonsolidasi. */
class Akun extends Model
{
    use HasGlobalId;

    protected $fillable = ['kode', 'nama', 'tipe', 'saldo_normal', 'kode_sistem', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public const TIPE = ['aset' => 'Aset', 'kewajiban' => 'Kewajiban', 'ekuitas' => 'Ekuitas', 'pendapatan' => 'Pendapatan', 'beban' => 'Beban'];

    protected static function booted(): void
    {
        static::deleting(function (self $a) {
            if ($a->kode_sistem) {
                throw ValidationException::withMessages(['akun' => "Akun {$a->kode} dipakai jurnal otomatis dan tidak dapat dihapus."]);
            }
        });
    }

    private static array $sistem = [];

    /** ID akun untuk jurnal otomatis berdasarkan kode_sistem (mis. "kas", "hpp"). */
    public static function sistem(string $kode): int
    {
        return static::$sistem[$kode] ??= (int) (static::where('kode_sistem', $kode)->value('id')
            ?? throw new \RuntimeException("Akun sistem '$kode' tidak ditemukan di bagan akun."));
    }

    public static function lupakan(): void
    {
        static::$sistem = [];
    }

    public function details()
    {
        return $this->hasMany(JurnalDetail::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** Saldo dengan tanda sesuai saldo normal akun. */
    public function saldoDari(float $debit, float $kredit): float
    {
        return $this->saldo_normal === 'D' ? $debit - $kredit : $kredit - $debit;
    }
}
