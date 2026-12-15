<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

/**
 * Triase IGD (skala 5 level gaya ATS/ESI) untuk satu kunjungan gawat darurat.
 *
 * Sistem memberi level saran dari survei primer (ABC), GCS & tanda vital; petugas boleh menaikkan level,
 * tetapi menurunkan (lebih ringan) dari saran wajib disertai alasan — jejak ini dibutuhkan untuk audit mutu IGD.
 */
class IgdTriase extends Model
{
    use HasGlobalId, MilikOutlet;

    /** [label, warna badge, target waktu tanggap dokter dalam menit] */
    public const LEVEL = [
        1 => ['Resusitasi', 'rose', 0],
        2 => ['Emergensi', 'orange', 10],
        3 => ['Urgen', 'amber', 30],
        4 => ['Semi-urgen', 'emerald', 60],
        5 => ['Tidak gawat', 'sky', 120],
        0 => ['Meninggal saat tiba (DOA)', 'slate', 0],
    ];

    public const CARA_DATANG = ['sendiri' => 'Datang sendiri', 'keluarga' => 'Diantar keluarga', 'ambulans' => 'Ambulans', 'rujukan' => 'Rujukan faskes lain', 'polisi' => 'Polisi / pihak lain'];

    public const AIRWAY = ['bebas' => 'Bebas', 'parsial' => 'Sumbatan parsial', 'total' => 'Sumbatan total'];

    public const BREATHING = ['normal' => 'Normal', 'distres_ringan' => 'Distres ringan', 'distres_berat' => 'Distres berat', 'henti' => 'Henti napas'];

    public const CIRCULATION = ['normal' => 'Normal', 'pucat' => 'Pucat / akral dingin', 'syok' => 'Tanda syok', 'henti' => 'Henti jantung'];

    /** Kategori triase menurut SATUSEHAT (Observation SNOMED 273887006 "Triage index"): [label, kode SNOMED, display]. */
    public const WARNA = ['merah' => ['Merah', '371240000', 'Red'], 'kuning' => ['Kuning', '371244009', 'Yellow'], 'hijau' => ['Hijau', '371246006', 'Green'], 'hitam' => ['Hitam', '371252007', 'Black']];

    public const DISPOSISI = ['pulang' => 'Pulang', 'rawat_inap' => 'Rawat inap', 'rujuk' => 'Dirujuk', 'aps' => 'Pulang atas permintaan sendiri', 'meninggal' => 'Meninggal'];

    protected $fillable = ['outlet_id', 'kunjungan_id', 'tiba_at', 'cara_datang', 'pengantar', 'rujukan_dari', 'jenis_kasus', 'mekanisme',
        'airway', 'breathing', 'circulation', 'exposure', 'warna_triase', 'gcs_e', 'gcs_v', 'gcs_m', 'td_sistolik', 'td_diastolik', 'nadi', 'respirasi', 'suhu', 'spo2', 'nyeri',
        'level', 'level_saran', 'alasan_level', 'triase_at', 'petugas_id', 'disposisi', 'disposisi_at', 'catatan_disposisi'];

    protected function casts(): array
    {
        return ['tiba_at' => 'datetime', 'triase_at' => 'datetime', 'disposisi_at' => 'datetime', 'suhu' => 'float'];
    }

    public function kunjungan()
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function petugas()
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function gcs(): ?int
    {
        return $this->gcs_e && $this->gcs_v && $this->gcs_m ? $this->gcs_e + $this->gcs_v + $this->gcs_m : null;
    }

    /**
     * Level saran dari temuan objektif (level paling gawat yang terpenuhi).
     *
     * @param  array<string, mixed>  $d
     */
    public static function saran(array $d): int
    {
        $n = fn (string $k): ?float => isset($d[$k]) && $d[$k] !== '' && $d[$k] !== null ? (float) $d[$k] : null;
        $gcs = $n('gcs_e') && $n('gcs_v') && $n('gcs_m') ? $n('gcs_e') + $n('gcs_v') + $n('gcs_m') : null;
        [$sis, $nadi, $rr, $spo2, $suhu, $nyeri] = [$n('td_sistolik'), $n('nadi'), $n('respirasi'), $n('spo2'), $n('suhu'), $n('nyeri')];

        // Level 1 — resusitasi segera
        if (($d['airway'] ?? null) === 'total' || in_array($d['breathing'] ?? null, ['henti', 'distres_berat'], true)
            || in_array($d['circulation'] ?? null, ['henti', 'syok'], true)
            || ($gcs !== null && $gcs <= 8) || ($sis !== null && $sis < 80) || ($spo2 !== null && $spo2 < 85)
            || ($rr !== null && ($rr < 8 || $rr > 35)) || ($nadi !== null && ($nadi < 40 || $nadi > 150))) {
            return 1;
        }
        // Level 2 — emergensi
        if (($d['airway'] ?? null) === 'parsial' || ($d['breathing'] ?? null) === 'distres_ringan' || ($d['circulation'] ?? null) === 'pucat'
            || ($gcs !== null && $gcs <= 12) || ($sis !== null && ($sis < 90 || $sis >= 200)) || ($spo2 !== null && $spo2 < 90)
            || ($rr !== null && ($rr < 10 || $rr > 30)) || ($nadi !== null && ($nadi < 50 || $nadi > 130)) || ($nyeri !== null && $nyeri >= 8)) {
            return 2;
        }
        // Level 3 — urgen
        if (($gcs !== null && $gcs < 15) || ($sis !== null && ($sis < 100 || $sis >= 180)) || ($spo2 !== null && $spo2 < 94)
            || ($rr !== null && $rr > 24) || ($nadi !== null && $nadi > 110) || ($suhu !== null && ($suhu >= 39 || $suhu < 35))
            || ($nyeri !== null && $nyeri >= 5) || ($d['jenis_kasus'] ?? null) === 'trauma') {
            return 3;
        }
        // Level 4 — semi-urgen (keluhan dengan nyeri ringan/demam)
        if (($nyeri !== null && $nyeri >= 1) || ($suhu !== null && $suhu >= 37.5)) {
            return 4;
        }

        return 5;
    }

    public function levelLabel(): string
    {
        return $this->level === null ? 'Belum ditriase' : self::LEVEL[$this->level][0];
    }

    public function levelWarna(): string
    {
        return $this->level === null ? 'slate' : self::LEVEL[$this->level][1];
    }

    /** Waktu tunggu tiba → ditangani dokter (menit), null bila belum ditangani. */
    public function waktuTanggap(): ?int
    {
        $dipanggil = $this->kunjungan?->dipanggil_at;

        return $dipanggil ? (int) max(0, $this->tiba_at->diffInMinutes($dipanggil)) : null;
    }

    /** Tanggap melebihi target level triase. */
    public function lewatTarget(): bool
    {
        if ($this->level === null || $this->level === 0) {
            return false;
        }
        $target = self::LEVEL[$this->level][2];
        $menit = $this->waktuTanggap() ?? (int) $this->tiba_at->diffInMinutes(now());

        return $menit > $target;
    }
}
