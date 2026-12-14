<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

class Rujukan extends Model
{
    use HasGlobalId;

    protected $fillable = ['kunjungan_id', 'jenis', 'kd_spesialis', 'nm_spesialis', 'kd_subspesialis', 'nm_subspesialis', 'kd_sarana', 'nm_sarana',
        'kd_khusus', 'nm_khusus', 'kd_ppk', 'nm_ppk', 'alamat_ppk', 'telp_ppk', 'tgl_est_rujuk', 'tgl_akhir_rujuk', 'kd_tacc', 'alasan_tacc',
        'catatan', 'tujuan_perawatan', 'no_rujukan', 'status', 'error', 'user_id'];
    protected $casts = ['tgl_est_rujuk' => 'date', 'tgl_akhir_rujuk' => 'date', 'kd_tacc' => 'integer'];

    /** Rujukan FKTP berlaku 90 hari sejak tanggal rencana rujuk. */
    public const MASA_BERLAKU_HARI = 90;

    public const TACC = [
        -1 => 'Tidak ada',
        1 => 'Time — waktu perjalanan penyakit',
        2 => 'Age — usia pasien',
        3 => 'Complication — komplikasi',
        4 => 'Comorbidity — penyakit penyerta',
    ];

    public const ALASAN_TACC = [
        1 => ['< 3 Hari', '>= 3 - 7 Hari', '>= 7 Hari'],
        2 => ['< 1 Bulan', '>= 1 Bulan s/d < 12 Bulan', '>= 1 Tahun s/d < 5 Tahun', '>= 5 Tahun s/d < 12 Tahun', '>= 12 Tahun s/d < 55 Tahun', '>= 55 Tahun'],
    ];

    public const STATUS = [
        'lokal' => ['Non-BPJS (cetak)', 'slate'],
        'draft' => ['Belum dikirim', 'amber'],
        'terkirim' => ['Terkirim ke PCare', 'emerald'],
        'gagal' => ['Gagal kirim', 'rose'],
    ];

    public function kunjungan() { return $this->belongsTo(Kunjungan::class); }
    public function user() { return $this->belongsTo(User::class); }

    public function isBpjs(): bool { return $this->jenis !== 'manual'; }

    public function tujuanLabel(): string
    {
        if ($this->jenis === 'khusus') {
            return trim(($this->nm_khusus ?: $this->kd_khusus).($this->nm_subspesialis ? ' · '.$this->nm_subspesialis : ''));
        }
        return $this->nm_subspesialis ?: ($this->nm_spesialis ?: '-');
    }

    public function statusLabel(): array { return self::STATUS[$this->status] ?? [$this->status, 'slate']; }
}
