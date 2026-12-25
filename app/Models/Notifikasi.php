<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Notifikasi untuk peran di satu outlet atau untuk satu pengguna (lihat App\Services\Notif). */
class Notifikasi extends Model
{
    public const UPDATED_AT = null;

    public const LEVEL = ['info' => 'sky', 'penting' => 'amber', 'darurat' => 'rose'];

    protected $fillable = ['outlet_id', 'role', 'user_id', 'jenis', 'judul', 'pesan', 'url', 'level'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** Notifikasi yang ditujukan ke pengguna ini di outlet aktif (per peran atau langsung). Admin menerima semua peran. */
    public function scopeUntuk(Builder $q, User $user): Builder
    {
        return $q->where('outlet_id', Outlet::aktif()->id)->where(fn ($w) => $w->where('user_id', $user->id)
            ->orWhere(fn ($r) => $r->whereNull('user_id')->when($user->role !== 'admin', fn ($x) => $x->whereIn('role', $user->peranAktif()))));
    }

    public function scopeBelumDibaca(Builder $q, User $user): Builder
    {
        return $q->whereNotExists(fn ($s) => $s->from('notifikasi_dibaca')->whereColumn('notifikasi_dibaca.notifikasi_id', 'notifikasis.id')->where('notifikasi_dibaca.user_id', $user->id));
    }

    /** @return array<string, mixed> */
    public function untukKlien(bool $dibaca = false): array
    {
        return ['id' => $this->id, 'jenis' => $this->jenis, 'judul' => $this->judul, 'pesan' => $this->pesan, 'url' => $this->url,
            'level' => $this->level, 'waktu' => $this->created_at?->toIso8601String(), 'dibaca' => $dibaca];
    }
}
