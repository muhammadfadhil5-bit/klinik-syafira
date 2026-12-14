<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan ambulans: panggilan → berangkat → tiba di lokasi → selesai (tagihan dibuat) atau batal.
 * Waktu tanggap (panggilan → tiba di lokasi) dipakai sebagai indikator mutu layanan ambulans gawat darurat.
 */
class AmbulansTugas extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $table = 'ambulans_tugas';

    public const JENIS = ['gawat_darurat' => 'Jemput gawat darurat', 'rujukan' => 'Rujukan ke RS', 'antar_jemput' => 'Antar / jemput pasien', 'jenazah' => 'Mobil jenazah'];

    /** [label, warna badge] */
    public const STATUS = [
        'diminta' => ['Menunggu berangkat', 'amber'],
        'berangkat' => ['Dalam perjalanan', 'sky'],
        'tiba' => ['Di lokasi / antar', 'violet'],
        'selesai' => ['Selesai', 'emerald'],
        'batal' => ['Batal', 'slate'],
    ];

    /** Target waktu tanggap ambulans gawat darurat (menit). */
    public const TARGET_TANGGAP = 30;

    protected $fillable = ['outlet_id', 'no_tugas', 'ambulans_id', 'pasien_id', 'jenis', 'darurat', 'pemohon', 'telepon', 'alamat_jemput', 'tujuan',
        'kondisi', 'sopir', 'pendamping_id', 'status', 'diminta_at', 'berangkat_at', 'tiba_at', 'selesai_at', 'km_awal', 'km_akhir',
        'catatan', 'alasan_batal', 'kunjungan_id', 'dibuat_oleh'];

    protected function casts(): array
    {
        return ['darurat' => 'boolean', 'diminta_at' => 'datetime', 'berangkat_at' => 'datetime', 'tiba_at' => 'datetime', 'selesai_at' => 'datetime'];
    }

    public function ambulans(): BelongsTo
    {
        return $this->belongsTo(Ambulans::class);
    }

    public function pasien(): BelongsTo
    {
        return $this->belongsTo(Pasien::class);
    }

    public function pendamping(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pendamping_id');
    }

    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function aktif(): bool
    {
        return in_array($this->status, ['diminta', 'berangkat', 'tiba'], true);
    }

    public function jarak(): ?int
    {
        return $this->km_awal !== null && $this->km_akhir !== null ? max(0, $this->km_akhir - $this->km_awal) : null;
    }

    /** Menit dari panggilan sampai ambulans tiba di lokasi. */
    public function waktuTanggap(): ?int
    {
        return $this->tiba_at ? (int) $this->diminta_at->diffInMinutes($this->tiba_at) : null;
    }

    public function lewatTarget(): bool
    {
        if (! $this->darurat) {
            return false;
        }

        return ($this->waktuTanggap() ?? (int) $this->diminta_at->diffInMinutes(now())) > self::TARGET_TANGGAP && ($this->tiba_at || $this->aktif());
    }

    public static function nomorBaru(): string
    {
        $awalan = Outlet::aktif()->awalan('AMB').now()->format('ymd');
        $urut = static::semuaOutlet()->where('no_tugas', 'like', $awalan.'%')->lockForUpdate()->count() + 1;

        return $awalan.str_pad((string) $urut, 3, '0', STR_PAD_LEFT);
    }
}
