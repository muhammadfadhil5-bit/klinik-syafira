<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/** Catatan Perkembangan Pasien Terintegrasi (SOAP per profesi) + tanda vital. */
class RanapCppt extends Model
{
    use HasGlobalId;

    protected $fillable = ['rawat_inap_id', 'waktu', 'profesi', 'subjektif', 'objektif', 'asesmen', 'plan', 'instruksi',
        'tekanan_darah', 'nadi', 'suhu', 'respirasi', 'spo2', 'user_id', 'verifikasi_dpjp_by', 'verifikasi_dpjp_at'];

    protected $casts = ['waktu' => 'datetime', 'verifikasi_dpjp_at' => 'datetime', 'suhu' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function verifikator()
    {
        return $this->belongsTo(User::class, 'verifikasi_dpjp_by');
    }

    public function rawatInap()
    {
        return $this->belongsTo(RawatInap::class);
    }

    /** Early warning sederhana (NEWS2 parsial dari tanda vital yang tersedia). */
    public function skorEws(): ?int
    {
        if (! $this->nadi && ! $this->suhu && ! $this->respirasi && ! $this->spo2 && ! $this->tekanan_darah) {
            return null;
        }
        $s = 0;
        if ($r = $this->respirasi) {
            $s += $r <= 8 ? 3 : ($r <= 11 ? 1 : ($r <= 20 ? 0 : ($r <= 24 ? 2 : 3)));
        }
        if ($o = $this->spo2) {
            $s += $o <= 91 ? 3 : ($o <= 93 ? 2 : ($o <= 95 ? 1 : 0));
        }
        if ($t = $this->suhu) {
            $s += $t <= 35.0 ? 3 : ($t <= 36.0 ? 1 : ($t <= 38.0 ? 0 : ($t <= 39.0 ? 1 : 2)));
        }
        if ($n = $this->nadi) {
            $s += $n <= 40 ? 3 : ($n <= 50 ? 1 : ($n <= 90 ? 0 : ($n <= 110 ? 1 : ($n <= 130 ? 2 : 3))));
        }
        if ($this->tekanan_darah && preg_match('/^(\d{2,3})\//', $this->tekanan_darah, $m)) {
            $sis = (int) $m[1];
            $s += $sis <= 90 ? 3 : ($sis <= 100 ? 2 : ($sis <= 110 ? 1 : ($sis <= 219 ? 0 : 3)));
        }

        return $s;
    }

    public function ewsWarna(): string
    {
        $s = $this->skorEws();

        return $s === null ? 'slate' : ($s >= 7 ? 'rose' : ($s >= 5 ? 'amber' : ($s >= 1 ? 'sky' : 'emerald')));
    }
}
