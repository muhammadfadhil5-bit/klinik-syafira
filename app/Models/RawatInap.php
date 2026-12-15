<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Episode rawat inap: admisi → (pindah kamar) → CPPT harian, order → pulang & resume → pelunasan.
 * Biaya kamar dihitung per hari kalender (hari masuk dihitung, hari pulang tidak; minimal 1 hari).
 */
class RawatInap extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'no_ranap', 'pasien_id', 'kunjungan_id', 'penjamin_id', 'dokter_id', 'bed_id', 'asal', 'diagnosa_masuk', 'icd10_masuk_id', 'diet', 'catatan_admisi',
        'masuk_at', 'keluar_at', 'status', 'cara_pulang', 'icd10_id', 'resume', 'obat_pulang', 'instruksi_pulang', 'tanggal_kontrol',
        'no_invoice', 'total', 'diskon', 'ditanggung_penjamin', 'deposit_dipakai', 'dibayar', 'metode', 'lunas_at', 'kasir_id', 'user_id',
        'ss_status', 'ss_encounter_id', 'ss_resources', 'ss_error', 'ss_synced_at'];

    protected $casts = ['masuk_at' => 'datetime', 'keluar_at' => 'datetime', 'lunas_at' => 'datetime', 'tanggal_kontrol' => 'date',
        'total' => 'decimal:2', 'diskon' => 'decimal:2', 'ditanggung_penjamin' => 'decimal:2', 'deposit_dipakai' => 'decimal:2', 'dibayar' => 'decimal:2',
        'ss_resources' => 'array', 'ss_synced_at' => 'datetime'];

    public const STATUS = ['dirawat' => ['Dirawat', 'sky'], 'pulang' => ['Pulang — menunggu pelunasan', 'amber'], 'lunas' => ['Selesai', 'emerald'], 'batal' => ['Batal', 'slate']];

    public const ASAL = ['poli' => 'Poliklinik', 'igd' => 'IGD / Gawat darurat', 'vk' => 'Ruang bersalin (VK)', 'rujukan' => 'Rujukan masuk', 'langsung' => 'Datang langsung'];

    public const CARA_PULANG = ['sembuh' => 'Sembuh', 'membaik' => 'Membaik / kontrol', 'rujuk' => 'Dirujuk ke RS', 'aps' => 'Atas permintaan sendiri', 'meninggal' => 'Meninggal'];

    public const PROFESI = ['dokter' => 'Dokter', 'perawat' => 'Perawat', 'bidan' => 'Bidan', 'gizi' => 'Ahli gizi', 'farmasi' => 'Apoteker'];

    public function pasien()
    {
        return $this->belongsTo(Pasien::class);
    }

    public function kunjungan()
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function penjamin()
    {
        return $this->belongsTo(Penjamin::class);
    }

    public function dokter()
    {
        return $this->belongsTo(Dokter::class);
    }

    public function bed()
    {
        return $this->belongsTo(Bed::class);
    }

    /** Diagnosa masuk berkode ICD-10 (admisi dari kunjungan poli yang belum final). */
    public function icd10Masuk()
    {
        return $this->belongsTo(Icd10::class, 'icd10_masuk_id');
    }

    public function diagnosaAkhir()
    {
        return $this->belongsTo(Icd10::class, 'icd10_id');
    }

    public function kamars()
    {
        return $this->hasMany(RanapKamar::class)->orderBy('mulai');
    }

    public function cppts()
    {
        return $this->hasMany(RanapCppt::class)->orderByDesc('waktu');
    }

    public function tagihans()
    {
        return $this->hasMany(RanapTagihan::class)->orderBy('tanggal')->orderBy('id');
    }

    public function deposits()
    {
        return $this->hasMany(RanapDeposit::class)->orderBy('tanggal');
    }

    public function revisis()
    {
        return $this->hasMany(RevisiTransaksi::class)->latest('id');
    }

    public function kasir()
    {
        return $this->belongsTo(User::class, 'kasir_id');
    }

    public function aktif(): bool
    {
        return $this->status === 'dirawat';
    }

    /** Lama rawat (hari) per definisi BPJS/Kemenkes: tanggal keluar − tanggal masuk, minimal 1. */
    public function lamaRawat(?Carbon $sampai = null): int
    {
        $akhir = ($sampai ?? $this->keluar_at ?? now())->copy()->startOfDay();

        return max(1, (int) $this->masuk_at->copy()->startOfDay()->diffInDays($akhir));
    }

    /** Biaya kamar berjalan dari riwayat kamar (tiap pindah kamar dihitung sesuai tarif kelasnya). */
    public function biayaKamar(?Carbon $sampai = null): array
    {
        $sampai ??= $this->keluar_at ?? now();
        $baris = [];
        $kamars = $this->kamars()->with('bed.ruang')->get();
        foreach ($kamars as $i => $k) {
            $mulai = $k->mulai->copy()->startOfDay();
            $selesai = ($k->selesai ?? $sampai)->copy()->startOfDay();
            $hari = (int) $mulai->diffInDays($selesai);
            if ($i === $kamars->count() - 1 && $hari === 0 && collect($baris)->sum('hari') === 0) {
                $hari = 1;
            } // minimal 1 hari
            if ($hari <= 0) {
                continue;
            }
            $baris[] = ['uraian' => 'Kamar '.$k->bed->ruang->nama.' ('.(Ruang::KELAS[$k->kelas] ?? $k->kelas).') bed '.$k->bed->kode,
                'hari' => $hari, 'tarif' => (float) $k->tarif_harian, 'subtotal' => $hari * (float) $k->tarif_harian, 'mulai' => $k->mulai];
        }

        return $baris;
    }

    /** Rincian tagihan berjalan: kamar (dihitung) + item tagihan (visite, tindakan, obat, lain). */
    public function rincian(?Carbon $sampai = null): array
    {
        $kamar = $this->biayaKamar($sampai);
        $items = $this->tagihans()->get();
        $per = ['kamar' => collect($kamar)->sum('subtotal')];
        foreach (['visite', 'tindakan', 'obat', 'lain'] as $j) {
            $per[$j] = (float) $items->where('jenis', $j)->sum('subtotal');
        }
        $deposit = (float) $this->deposits()->sum('jumlah');
        $total = array_sum($per);

        return ['kamar' => $kamar, 'items' => $items, 'per_jenis' => $per, 'total' => $total, 'deposit' => $deposit];
    }

    public static function nomorBaru(Outlet $outlet): string
    {
        $awal = $outlet->awalan('RI').now()->format('ym');
        $n = static::semuaOutlet()->where('no_ranap', 'like', $awal.'%')->lockForUpdate()->count() + 1;

        return $awal.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
