<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bayi yang dilahirkan pada satu persalinan; bayi lahir hidup otomatis didaftarkan sebagai pasien baru. */
class PersalinanBayi extends Model
{
    use HasGlobalId;

    public const KEADAAN = ['hidup' => 'Lahir hidup', 'meninggal' => 'Lahir mati'];

    protected $fillable = ['persalinan_id', 'pasien_id', 'urutan', 'lahir_at', 'jenis_kelamin', 'keadaan', 'berat_gram', 'panjang_cm', 'lingkar_kepala_cm',
        'apgar_1', 'apgar_5', 'imd', 'vit_k', 'hb0', 'salep_mata', 'kelainan'];

    protected function casts(): array
    {
        return ['lahir_at' => 'datetime', 'imd' => 'boolean', 'vit_k' => 'boolean', 'hb0' => 'boolean', 'salep_mata' => 'boolean',
            'panjang_cm' => 'float', 'lingkar_kepala_cm' => 'float'];
    }

    public function persalinan(): BelongsTo
    {
        return $this->belongsTo(Persalinan::class);
    }

    public function pasien(): BelongsTo
    {
        return $this->belongsTo(Pasien::class);
    }

    /** BBLR < 2500 g, makrosomia ≥ 4000 g. */
    public function kategoriBerat(): ?string
    {
        return match (true) {
            $this->berat_gram === null => null,
            $this->berat_gram < 2500 => 'BBLR',
            $this->berat_gram >= 4000 => 'Makrosomia',
            default => 'Normal',
        };
    }

    /** APGAR menit ke-5: ≥ 7 normal, 4–6 asfiksia sedang, ≤ 3 asfiksia berat. */
    public function asfiksia(): ?string
    {
        return match (true) {
            $this->apgar_5 === null => null,
            $this->apgar_5 <= 3 => 'Asfiksia berat',
            $this->apgar_5 <= 6 => 'Asfiksia sedang',
            default => null,
        };
    }
}
