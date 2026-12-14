<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak audit append-only. Tidak memakai global scope outlet: auditor melihat seluruh outlet.
 * UPDATE/DELETE ditolak trigger database.
 */
class AuditLog extends Model
{
    use HasGlobalId;

    public const UPDATED_AT = null;

    public const KATEGORI = ['auth' => 'Login & sesi', 'data' => 'Perubahan data', 'request' => 'Aksi pengguna', 'sistem' => 'Sistem'];

    protected $fillable = ['outlet_id', 'user_id', 'user_nama', 'kategori', 'aksi', 'objek_tipe', 'objek_id', 'keterangan',
        'sebelum', 'sesudah', 'url', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['sebelum' => 'array', 'sesudah' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function objekLabel(): string
    {
        return $this->objek_tipe ? class_basename($this->objek_tipe).($this->objek_id ? ' #'.$this->objek_id : '') : '—';
    }
}
