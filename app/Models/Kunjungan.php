<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Kunjungan extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'no_registrasi', 'pasien_id', 'poli_id', 'dokter_id', 'penjamin_id', 'tanggal', 'no_antrian',
        'jenis', 'keluhan', 'status', 'dipanggil_at', 'selesai_periksa_at', 'created_by',
        'bpjs_status', 'bpjs_no_urut', 'bpjs_no_kunjungan', 'bpjs_error', 'bpjs_synced_at',
        'sumber', 'jam_praktek', 'bpjs_antrean', 'bpjs_antrean_error', 'ss_status', 'ss_encounter_id', 'ss_resources', 'ss_error', 'ss_synced_at'];
    protected $casts = ['tanggal' => 'date', 'dipanggil_at' => 'datetime', 'selesai_periksa_at' => 'datetime', 'bpjs_synced_at' => 'datetime', 'ss_synced_at' => 'datetime', 'ss_resources' => 'array'];

    public const STATUS = [
        'menunggu' => ['Menunggu', 'amber'],
        'dipanggil' => ['Dipanggil', 'sky'],
        'diperiksa' => ['Diperiksa', 'violet'],
        'farmasi' => ['Farmasi', 'pink'],
        'kasir' => ['Kasir', 'orange'],
        'selesai' => ['Selesai', 'emerald'],
        'batal' => ['Batal', 'slate'],
    ];

    public const BPJS_STATUS = [
        'belum' => ['Belum dikirim', 'slate'],
        'terdaftar' => ['Terdaftar PCare', 'sky'],
        'terkirim' => ['Kunjungan terkirim', 'emerald'],
        'gagal_daftar' => ['Gagal daftar', 'rose'],
        'gagal_kirim' => ['Gagal kirim', 'rose'],
        'dibatalkan' => ['Dibatalkan', 'slate'],
    ];

    public const SS_STATUS = [
        'belum' => ['Belum dikirim', 'slate'],
        'terkirim' => ['Terkirim', 'emerald'],
        'sebagian' => ['Sebagian', 'amber'],
        'gagal' => ['Gagal', 'rose'],
    ];

    public function pasien() { return $this->belongsTo(Pasien::class); }
    public function poli() { return $this->belongsTo(Poli::class); }
    public function dokter() { return $this->belongsTo(Dokter::class); }
    public function penjamin() { return $this->belongsTo(Penjamin::class); }
    public function pemeriksaan() { return $this->hasOne(Pemeriksaan::class); }
    public function diagnosas() { return $this->hasMany(KunjunganDiagnosa::class); }
    public function tindakans() { return $this->hasMany(KunjunganTindakan::class); }
    public function resep() { return $this->hasOne(Resep::class); }
    public function pembayaran() { return $this->hasOne(Pembayaran::class); }
    public function odontogram() { return $this->hasOne(Odontogram::class); }
    public function rujukan() { return $this->hasOne(Rujukan::class); }
    public function imunisasis() { return $this->hasMany(Imunisasi::class); }
    public function revisis() { return $this->hasMany(RevisiTransaksi::class)->latest('id'); }

    /**
     * Buat kunjungan dengan nomor antrean & registrasi berurutan (panggil di dalam transaksi).
     * Dipakai oleh loket pendaftaran dan WS Antrean Mobile JKN agar penomoran tidak bentrok.
     */
    public static function daftarkan(array $data, \Illuminate\Support\Carbon $tanggal): self
    {
        $outlet = Outlet::aktif();
        $hari = static::whereDate('tanggal', $tanggal); // global scope: outlet aktif
        $noAntrian = (int) (clone $hari)->where('poli_id', $data['poli_id'])->lockForUpdate()->max('no_antrian') + 1;
        $seq = (clone $hari)->lockForUpdate()->count() + 1;

        return static::create($data + [
            'outlet_id' => $outlet->id,
            'no_registrasi' => $outlet->awalan('REG').$tanggal->format('ymd').str_pad($seq, 4, '0', STR_PAD_LEFT),
            'tanggal' => $tanggal->toDateString(),
            'no_antrian' => $noAntrian,
            'jenis' => static::where('pasien_id', $data['pasien_id'])->exists() ? 'lama' : 'baru',
            'status' => 'menunggu',
            'created_by' => auth()->id(),
        ]);
    }

    public function scopeHariIni($q) { return $q->whereDate('tanggal', today()); }

    public function getKodeAntrianAttribute(): string
    {
        return ($this->poli?->kode ?? 'A') . '-' . str_pad($this->no_antrian, 3, '0', STR_PAD_LEFT);
    }

    public function statusLabel(): string { return self::STATUS[$this->status][0] ?? $this->status; }
    public function statusColor(): string { return self::STATUS[$this->status][1] ?? 'slate'; }
}
