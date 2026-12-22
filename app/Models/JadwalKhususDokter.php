<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pengecualian jadwal mingguan dokter pada rentang tanggal: tidak hadir (dengan/ tanpa dokter pengganti) atau jam praktik berbeda.
 */
class JadwalKhususDokter extends Model
{
    use HasGlobalId, MilikOutlet;

    public const JENIS = ['tidak_hadir' => 'Tidak hadir', 'ubah_jam' => 'Jam praktik berbeda'];

    protected $fillable = ['outlet_id', 'dokter_id', 'tanggal_mulai', 'tanggal_selesai', 'jenis', 'jam_praktek', 'dokter_pengganti_id', 'keterangan', 'user_id'];

    protected $casts = ['tanggal_mulai' => 'date', 'tanggal_selesai' => 'date'];

    public function dokter(): BelongsTo
    {
        return $this->belongsTo(Dokter::class);
    }

    public function pengganti(): BelongsTo
    {
        return $this->belongsTo(Dokter::class, 'dokter_pengganti_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<JadwalKhususDokter>  $q */
    public function scopePada(Builder $q, Carbon $tanggal): void
    {
        $q->whereDate('tanggal_mulai', '<=', $tanggal)->whereDate('tanggal_selesai', '>=', $tanggal);
    }

    public function tidakHadir(): bool
    {
        return $this->jenis === 'tidak_hadir';
    }

    public function rentang(): string
    {
        return $this->tanggal_mulai->equalTo($this->tanggal_selesai)
            ? $this->tanggal_mulai->translatedFormat('d M Y')
            : $this->tanggal_mulai->translatedFormat('d M').' – '.$this->tanggal_selesai->translatedFormat('d M Y');
    }
}
