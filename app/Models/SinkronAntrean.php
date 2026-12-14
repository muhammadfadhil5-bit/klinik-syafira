<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Antrean sinkron (outbox): satu baris = satu data (tabel + uuid) di server lokal outlet yang berubah
 * dan belum diterima pusat. Perubahan berulang pada data yang sama digabung ke satu baris tertunda.
 */
class SinkronAntrean extends Model
{
    public const AKSI = ['simpan' => 'Disimpan', 'hapus' => 'Dihapus'];

    protected $fillable = ['outlet_id', 'tabel', 'uuid', 'aksi', 'versi', 'berubah_at', 'terkirim_at', 'percobaan', 'galat'];

    protected $casts = ['berubah_at' => 'datetime', 'terkirim_at' => 'datetime', 'percobaan' => 'integer', 'versi' => 'integer'];

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @param  Builder<self>  $q */
    public function scopeTertunda(Builder $q): void
    {
        $q->whereNull('terkirim_at');
    }
}
