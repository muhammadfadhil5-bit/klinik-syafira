<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    use HasGlobalId, Notifiable;

    protected $fillable = ['name', 'username', 'email', 'password', 'role', 'akses_tambahan', 'is_active', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    /** Sama dengan default kolom di database, agar model yang baru dibuat langsung dianggap aktif. */
    protected $attributes = ['is_active' => true];

    public const ROLES = [
        'admin' => 'Administrator',
        'admin_outlet' => 'Admin Outlet (PIC)',
        'pendaftaran' => 'Pendaftaran',
        'perawat' => 'Perawat',
        'bidan' => 'Bidan',
        'dokter' => 'Dokter',
        'apoteker' => 'Apoteker',
        'analis' => 'Analis Laboratorium',
        'radiografer' => 'Radiografer',
        'fisioterapis' => 'Fisioterapis',
        'kasir' => 'Kasir',
        'inventory' => 'Inventory / Gudang',
        'purchasing' => 'Purchasing / Pengadaan',
        'keuangan' => 'Keuangan / Akuntansi',
        'manajer' => 'Manajer / Owner',
        'auditor' => 'Owner / Auditor',
    ];

    /**
     * Admin Outlet (PIC) ikut lolos di menu operasional non-klinis ini (pendaftaran, antrean, kasir, POS, stok, inventory,
     * purchasing, laporan kasir) untuk outlet yang ditugaskan. Menu klinis, keuangan, dan pusat tetap milik peran masing-masing.
     */
    public const PERAN_OPERASIONAL_PIC = ['pendaftaran', 'kasir', 'inventory', 'purchasing'];

    /** Peran yang boleh dibuat / diubah Admin Outlet (PIC) untuk petugas di outletnya. */
    public const PERAN_DIKELOLA_PIC = ['pendaftaran', 'perawat', 'bidan', 'dokter', 'apoteker', 'analis', 'radiografer', 'fisioterapis', 'kasir', 'inventory', 'purchasing'];

    /** Akses yang boleh ditambahkan admin ke satu akun, di luar peran utamanya. */
    public const AKSES_TAMBAHAN = ['kasir' => 'Kasir', 'pendaftaran' => 'Pendaftaran', 'perawat' => 'Perawat', 'kwitansi' => 'Atur kwitansi'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'last_login_at' => 'datetime', 'akses_tambahan' => 'array'];
    }

    protected static function booted(): void
    {
        // Akun dinonaktifkan atau password diganti → cookie "Ingat saya" lama tidak berlaku lagi
        static::updating(function (User $user) {
            if (($user->isDirty('is_active') && ! $user->is_active) || $user->isDirty('password')) {
                $user->remember_token = null;
            }
        });
    }

    public function dokter()
    {
        return $this->hasOne(Dokter::class);
    }

    public function outlets()
    {
        return $this->belongsToMany(Outlet::class);
    }

    /** Outlet yang boleh dibuka: administrator → semua outlet aktif, petugas → outlet yang ditugaskan. */
    public function outletDiizinkan()
    {
        return in_array($this->role, ['admin', 'auditor'], true)
            ? Outlet::active()->orderBy('kode')->get()
            : $this->outlets()->where('is_active', true)->orderBy('kode')->get();
    }

    /** Boleh melihat laporan gabungan beberapa outlet (owner/manajemen). */
    public function bisaKonsolidasi(): bool
    {
        return in_array($this->role, ['admin', 'manajer', 'auditor'], true);
    }

    /** Boleh membuka mode Pusat (dashboard manajemen gabungan semua outlet): admin / manajer dengan lebih dari satu outlet. */
    public function bisaModePusat(?Collection $outletDiizinkan = null): bool
    {
        return in_array($this->role, ['admin', 'manajer'], true) && ($outletDiizinkan ?? $this->outletDiizinkan())->count() > 1;
    }

    public function bolehAksesOutlet(Outlet $outlet): bool
    {
        return $outlet->is_active && (in_array($this->role, ['admin', 'auditor'], true) || $this->outlets()->whereKey($outlet->id)->exists());
    }

    public function hasRole(string ...$roles): bool
    {
        if ($this->role === 'admin' || array_intersect($roles, $this->peranAktif()) !== []) {
            return true;
        }

        return $this->role === 'admin_outlet' && array_intersect($roles, self::PERAN_OPERASIONAL_PIC) !== [];
    }

    /**
     * Peran utama ditambah akses yang dicentang admin.
     *
     * @return array<int, string>
     */
    public function peranAktif(): array
    {
        return array_merge([$this->role], array_intersect($this->akses_tambahan ?? [], array_keys(self::AKSES_TAMBAHAN)));
    }

    /** Admin boleh membuka lembar pemeriksaan, tetapi isian medis hanya oleh tenaga kesehatan. */
    public function hanyaLihatPemeriksaan(): bool
    {
        return $this->role === 'admin';
    }

    /** Perawat (termasuk lewat akses tambahan) mengisi tanda vital, asesmen awal, S, dan O saja. */
    public function pemeriksaanSebatasObjektif(): bool
    {
        return in_array('perawat', $this->peranAktif(), true) && ! array_intersect(['admin', 'dokter', 'bidan'], $this->peranAktif());
    }

    /** Administrator, PIC outlet ini, atau petugas outlet ini yang diberi akses "Atur kwitansi". */
    public function bisaAturKwitansi(Outlet $outlet): bool
    {
        return $this->bisaKelolaOutlet($outlet) || ($this->hasRole('kwitansi') && $this->bolehAksesOutlet($outlet));
    }

    public function isAdminOutlet(): bool
    {
        return $this->role === 'admin_outlet';
    }

    /** Boleh mengelola setelan, data master, dan petugas outlet ini: administrator pusat atau PIC yang ditugaskan di sana. */
    public function bisaKelolaOutlet(Outlet $outlet): bool
    {
        return $this->role === 'admin' || ($this->isAdminOutlet() && $this->outlets()->whereKey($outlet->id)->exists());
    }

    /**
     * Peran yang boleh diberikan pengguna ini saat mengelola akun.
     *
     * @return array<string, string>
     */
    public function peranYangBolehDikelola(): array
    {
        return $this->role === 'admin' ? self::ROLES : array_intersect_key(self::ROLES, array_flip(self::PERAN_DIKELOLA_PIC));
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }

    public function initials(): string
    {
        return collect(explode(' ', preg_replace('/^(dr\.?|drg\.?)\s*/i', '', $this->name)))
            ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    }
}
