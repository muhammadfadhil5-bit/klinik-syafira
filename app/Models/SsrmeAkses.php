<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Jejak akses SATUSEHAT Rekam Medis Elektronik (SSRME / RME Nasional) untuk satu pasien.
 * Normal: CHLink → pasien menyetujui lewat SATUSEHAT Mobile → SHLink dibuka SDM kesehatan.
 * Darurat: bypass consent (type_medical_summary EMERGENCY) dengan alasan & data pengantar/wali.
 * URL SHLink tidak pernah disimpan (URL sensitif); hanya diteruskan langsung ke peramban.
 * Tautan persetujuan (verificationUrl) hanya disimpan di cache server sampai kedaluwarsa, tidak di basis data
 * (tabel ini ikut sinkron hibrid antar-server, dan tautan tidak perlu dipertahankan setelah kedaluwarsa).
 */
class SsrmeAkses extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $table = 'ssrme_akses';

    public const STATUS = [
        'menunggu' => ['Menunggu persetujuan pasien', 'amber'],
        'dibuka' => ['RME Nasional dibuka', 'emerald'],
        'gagal' => ['Gagal', 'rose'],
    ];

    protected $fillable = ['outlet_id', 'pasien_id', 'kunjungan_id', 'dokter_id', 'user_id', 'jenis', 'status', 'alasan', 'pengantar_nama',
        'pengantar_hubungan', 'pengantar_telepon', 'shlink_id', 'consent_id', 'kedaluwarsa_at', 'dibuka_at', 'jumlah_dibuka',
        'request_id', 'galat'];

    protected function casts(): array
    {
        return ['kedaluwarsa_at' => 'datetime', 'dibuka_at' => 'datetime'];
    }

    /** Tautan persetujuan untuk pasien (null bila sudah kedaluwarsa / dibuat di server lain). */
    public function tautanPersetujuan(): ?string
    {
        return Cache::get('ssrme_consent_'.$this->uuid);
    }

    public function simpanTautanPersetujuan(?string $url): void
    {
        if ($url) {
            Cache::put('ssrme_consent_'.$this->uuid, $url, $this->kedaluwarsa_at && $this->kedaluwarsa_at->isFuture() ? $this->kedaluwarsa_at : now()->addMinutes(30));
        }
    }

    public function pasien()
    {
        return $this->belongsTo(Pasien::class);
    }

    public function kunjungan()
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function dokter()
    {
        return $this->belongsTo(Dokter::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function darurat(): bool
    {
        return $this->jenis === 'darurat';
    }

    /** Tautan persetujuan masih bisa dipakai (belum kedaluwarsa). */
    public function masihBerlaku(): bool
    {
        return $this->kedaluwarsa_at === null || $this->kedaluwarsa_at->isFuture();
    }
}
