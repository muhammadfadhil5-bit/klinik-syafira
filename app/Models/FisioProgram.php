<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Program fisioterapi satu pasien: asesmen awal (VAS, ROM, MMT), diagnosa & tujuan fisioterapi, modalitas bawaan,
 * rencana jumlah sesi, lalu evaluasi akhir. Tiap sesi tercatat sebagai kunjungan unit fisioterapi yang ditagihkan di kasir.
 */
class FisioProgram extends Model
{
    use HasGlobalId, MilikOutlet;

    /** [label, warna badge] */
    public const STATUS = ['aktif' => ['Berjalan', 'sky'], 'selesai' => ['Selesai', 'emerald'], 'dihentikan' => ['Dihentikan', 'slate']];

    protected $fillable = ['outlet_id', 'pasien_id', 'dokter_id', 'fisioterapis_id', 'mulai', 'diagnosa_medis', 'icd10_id', 'keluhan', 'vas_awal',
        'rom', 'kekuatan_otot', 'pemeriksaan_khusus', 'diagnosa_fisio', 'tujuan', 'modalitas', 'rencana_sesi', 'frekuensi',
        'status', 'vas_akhir', 'evaluasi', 'selesai_at'];

    protected function casts(): array
    {
        return ['mulai' => 'date', 'modalitas' => 'array', 'selesai_at' => 'datetime'];
    }

    public function pasien(): BelongsTo
    {
        return $this->belongsTo(Pasien::class);
    }

    public function dokter(): BelongsTo
    {
        return $this->belongsTo(Dokter::class);
    }

    public function fisioterapis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fisioterapis_id');
    }

    public function icd10(): BelongsTo
    {
        return $this->belongsTo(Icd10::class);
    }

    public function sesis(): HasMany
    {
        return $this->hasMany(FisioSesi::class)->orderBy('sesi_ke');
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusWarna(): string
    {
        return self::STATUS[$this->status][1] ?? 'slate';
    }

    /** VAS terbaru: sesudah terapi sesi terakhir, atau VAS awal bila belum ada sesi. */
    public function vasTerakhir(): ?int
    {
        $sesi = $this->relationLoaded('sesis') ? $this->sesis->last() : $this->sesis()->reorder('sesi_ke', 'desc')->first();

        return $this->vas_akhir ?? $sesi?->vas_sesudah ?? $sesi?->vas_sebelum ?? $this->vas_awal;
    }

    /** Penurunan nyeri dari VAS awal (positif = membaik). */
    public function perbaikanVas(): ?int
    {
        $akhir = $this->vasTerakhir();

        return $this->vas_awal !== null && $akhir !== null ? $this->vas_awal - $akhir : null;
    }

    public function jumlahSesi(): int
    {
        return $this->relationLoaded('sesis') ? $this->sesis->count() : $this->sesis()->count();
    }

    /** Sesi sudah mencapai rencana → saatnya evaluasi (lanjut program baru / selesai). */
    public function perluEvaluasi(): bool
    {
        return $this->status === 'aktif' && $this->jumlahSesi() >= $this->rencana_sesi;
    }

    /** @return Collection<int, Tindakan> */
    public function tindakanModalitas()
    {
        return Tindakan::whereIn('id', $this->modalitas ?? [])->get();
    }
}
