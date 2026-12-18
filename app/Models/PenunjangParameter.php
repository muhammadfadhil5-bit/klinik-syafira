<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Parameter hasil satu pemeriksaan laboratorium beserta satuan & nilai rujukan. */
class PenunjangParameter extends Model
{
    use HasGlobalId;

    protected $fillable = ['tindakan_id', 'nama', 'loinc_kode', 'satuan', 'rujukan_min', 'rujukan_max', 'rujukan_teks', 'urutan'];

    protected function casts(): array
    {
        return ['rujukan_min' => 'float', 'rujukan_max' => 'float'];
    }

    public function tindakan()
    {
        return $this->belongsTo(Tindakan::class);
    }

    /** Teks nilai rujukan untuk dicetak, mis. "70 – 110" atau "Negatif". */
    public function rujukan(): string
    {
        if ($this->rujukan_teks) {
            return $this->rujukan_teks;
        }
        $f = fn (?float $n) => $n === null ? null : rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');

        return match (true) {
            $this->rujukan_min !== null && $this->rujukan_max !== null => $f($this->rujukan_min).' – '.$f($this->rujukan_max),
            $this->rujukan_min !== null => '≥ '.$f($this->rujukan_min),
            $this->rujukan_max !== null => '≤ '.$f($this->rujukan_max),
            default => '',
        };
    }

    /** Penanda hasil di luar rujukan: H (tinggi), L (rendah), atau null. Nilai non-angka tidak ditandai. */
    public function flag(?string $nilai): ?string
    {
        $angka = $nilai === null ? null : str_replace(',', '.', trim($nilai));
        if ($angka === null || $angka === '' || ! is_numeric($angka)) {
            return null;
        }
        $n = (float) $angka;
        if ($this->rujukan_max !== null && $n > $this->rujukan_max) {
            return 'H';
        }
        if ($this->rujukan_min !== null && $n < $this->rujukan_min) {
            return 'L';
        }

        return null;
    }
}
