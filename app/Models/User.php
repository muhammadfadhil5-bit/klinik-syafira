<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable, HasGlobalId;

    protected $fillable = ['name', 'username', 'email', 'password', 'role', 'is_active', 'last_login_at'];
    protected $hidden = ['password', 'remember_token'];

    public const ROLES = [
        'admin' => 'Administrator',
        'pendaftaran' => 'Pendaftaran',
        'perawat' => 'Perawat',
        'dokter' => 'Dokter',
        'apoteker' => 'Apoteker',
        'kasir' => 'Kasir',
        'inventory' => 'Inventory / Gudang',
        'purchasing' => 'Purchasing / Pengadaan',
        'keuangan' => 'Keuangan / Akuntansi',
        'manajer' => 'Manajer / Owner',
    ];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'last_login_at' => 'datetime'];
    }

    public function dokter() { return $this->hasOne(Dokter::class); }
    public function outlets() { return $this->belongsToMany(Outlet::class); }

    /** Outlet yang boleh dibuka: administrator → semua outlet aktif, petugas → outlet yang ditugaskan. */
    public function outletDiizinkan()
    {
        return $this->role === 'admin'
            ? Outlet::active()->orderBy('kode')->get()
            : $this->outlets()->where('is_active', true)->orderBy('kode')->get();
    }

    /** Boleh melihat laporan gabungan beberapa outlet (owner/manajemen). */
    public function bisaKonsolidasi(): bool
    {
        return in_array($this->role, ['admin', 'manajer'], true);
    }

    public function bolehAksesOutlet(Outlet $outlet): bool
    {
        return $outlet->is_active && ($this->role === 'admin' || $this->outlets()->whereKey($outlet->id)->exists());
    }

    public function hasRole(string ...$roles): bool
    {
        return $this->role === 'admin' || in_array($this->role, $roles, true);
    }

    public function roleLabel(): string { return self::ROLES[$this->role] ?? $this->role; }

    public function initials(): string
    {
        return collect(explode(' ', preg_replace('/^(dr\.?|drg\.?)\s*/i', '', $this->name)))
            ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    }
}
