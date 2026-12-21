<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class RmeAkses extends Model
{
    use HasGlobalId, MilikOutlet;

    public const UPDATED_AT = null;

    protected $table = 'rme_akses';

    protected $fillable = ['outlet_id', 'user_id', 'pasien_id', 'kunjungan_id', 'aksi', 'ip'];

    public const AKSI = ['lihat' => ['Melihat', 'slate'], 'cetak' => ['Mencetak', 'sky'], 'addendum' => ['Addendum', 'amber'], 'lihat_arsip' => ['Melihat arsip lama', 'violet']];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pasien()
    {
        return $this->belongsTo(Pasien::class);
    }

    public function kunjungan()
    {
        return $this->belongsTo(Kunjungan::class);
    }

    /** Catat akses rekam medis (jejak audit). */
    public static function catat(int $pasienId, string $aksi, ?int $kunjunganId = null): void
    {
        if (! auth()->check()) {
            return;
        }
        static::create([
            'user_id' => auth()->id(), 'pasien_id' => $pasienId, 'kunjungan_id' => $kunjunganId,
            'aksi' => $aksi, 'ip' => request()->ip(),
        ]);
    }
}
