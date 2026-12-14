<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fee jasa medis satu dokter untuk satu tindakan: persen dari tarif atau nominal per tindakan. */
class FeeDokterTindakan extends Model
{
    use HasGlobalId;

    public const JENIS = ['persen' => '% dari tarif', 'nominal' => 'Rp per tindakan'];

    protected $fillable = ['dokter_id', 'tindakan_id', 'jenis', 'nilai'];

    protected function casts(): array
    {
        return ['nilai' => 'decimal:2'];
    }

    public function dokter(): BelongsTo
    {
        return $this->belongsTo(Dokter::class);
    }

    public function tindakan(): BelongsTo
    {
        return $this->belongsTo(Tindakan::class);
    }

    /** Fee untuk tindakan dengan subtotal & qty tertentu. */
    public function hitung(float $subtotal, float $qty): float
    {
        return $this->jenis === 'nominal'
            ? round((float) $this->nilai * $qty, 2)
            : round($subtotal * (float) $this->nilai / 100, 2);
    }
}
