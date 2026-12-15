<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Pemeriksaan extends Model
{
    use HasGlobalId;

    protected $fillable = ['kunjungan_id', 'tekanan_darah', 'nadi', 'suhu', 'respirasi', 'spo2', 'berat_badan', 'tinggi_badan',
        'subjektif', 'keluhan_snomed', 'objektif', 'asesmen', 'plan', 'tindak_lanjut', 'kondisi_pulang', 'tanggal_kontrol', 'user_id', 'final_at', 'final_by', 'hash'];
    protected $casts = ['tanggal_kontrol' => 'date', 'final_at' => 'datetime'];

    public function kunjungan() { return $this->belongsTo(Kunjungan::class); }
    public function finalOleh() { return $this->belongsTo(User::class, 'final_by'); }
    public function addendums() { return $this->hasMany(RmeAddendum::class)->oldest(); }

    public function getImtAttribute(): ?float
    {
        if (! $this->berat_badan || ! $this->tinggi_badan) return null;
        $m = $this->tinggi_badan / 100;
        return round($this->berat_badan / ($m * $m), 1);
    }

    public function getSistolAttribute(): ?int
    {
        return $this->tekanan_darah ? (int) explode('/', $this->tekanan_darah)[0] : null;
    }

    public function getDiastolAttribute(): ?int
    {
        return $this->tekanan_darah ? (int) (explode('/', $this->tekanan_darah)[1] ?? 0) : null;
    }

    public function isFinal(): bool { return $this->final_at !== null; }

    /** Sidik isi klinis saat finalisasi — untuk mendeteksi perubahan di luar alur addendum. */
    public function hitungHash(): string
    {
        $k = $this->kunjungan()->with(['diagnosas.icd10', 'tindakans', 'resep.items', 'imunisasis'])->first();
        return hash('sha256', json_encode([
            $this->only(['kunjungan_id', 'tekanan_darah', 'nadi', 'suhu', 'respirasi', 'spo2', 'berat_badan', 'tinggi_badan',
                'subjektif', 'objektif', 'asesmen', 'plan', 'tindak_lanjut']),
            $this->tanggal_kontrol?->toDateString(),
            $k->diagnosas->map(fn ($d) => [$d->icd10->kode, $d->jenis])->values(),
            $k->tindakans->map(fn ($t) => [$t->tindakan_id, $t->qty])->values(),
            $k->resep?->items->map(fn ($i) => [$i->obat_id, $i->qty, $i->aturan_pakai])->values(),
        ] + ($k->imunisasis->isNotEmpty() ? [5 => $k->imunisasis->map(fn ($i) => [$i->vaksin_id, $i->dosis_ke, $i->no_batch, $i->kedaluwarsa?->toDateString(), $i->rute, $i->lokasi])->values()] : [])
            + ($this->kondisi_pulang ? [6 => $this->kondisi_pulang] : [])));
    }

    public function finalisasi(int $userId): void
    {
        $this->forceFill(['final_at' => now(), 'final_by' => $userId])->save();
        $this->forceFill(['hash' => $this->hitungHash()])->save();
    }

    public function utuh(): bool
    {
        return ! $this->isFinal() || ($this->hash !== null && hash_equals($this->hash, $this->hitungHash()));
    }
}
