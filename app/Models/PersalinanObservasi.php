<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris observasi partograf (kala I) atau pemantauan kala IV. */
class PersalinanObservasi extends Model
{
    use HasGlobalId;

    protected $fillable = ['persalinan_id', 'waktu', 'djj', 'pembukaan', 'penurunan', 'his_per_10', 'his_detik', 'air_ketuban', 'molase',
        'td_sistolik', 'td_diastolik', 'nadi', 'suhu', 'kontraksi_uterus', 'perdarahan_ml', 'catatan', 'petugas_id'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'suhu' => 'float'];
    }

    public function persalinan(): BelongsTo
    {
        return $this->belongsTo(Persalinan::class);
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }
}
