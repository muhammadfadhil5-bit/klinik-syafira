<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Dokter extends Model
{
    use Concerns\PunyaIdSatuSehat;

    public function kolomIdSatuSehat(): string
    {
        return 'ihs_number';
    }

    use HasGlobalId, MilikOutlet;

    /** Hari pada jadwal mingguan yang tampil di halaman depan; kolomnya jadwal_{kunci}. */
    public const HARI = ['senin' => 'Senin', 'selasa' => 'Selasa', 'rabu' => 'Rabu', 'kamis' => 'Kamis', 'jumat' => 'Jumat', 'sabtu' => 'Sabtu', 'minggu' => 'Minggu', 'libur' => 'Libur Nasional'];

    protected $fillable = ['outlet_id', 'user_id', 'poli_id', 'nama', 'nik', 'ihs_number', 'sip', 'kd_dokter_bpjs', 'jam_praktek', 'jadwal_senin', 'jadwal_selasa', 'jadwal_rabu', 'jadwal_kamis', 'jadwal_jumat', 'jadwal_sabtu', 'jadwal_minggu', 'jadwal_libur', 'kuota_harian', 'spesialis', 'telepon', 'tarif_konsul', 'jasa_konsul_persen', 'jasa_tindakan_persen', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'tarif_konsul' => 'decimal:2'];

    /** @var array<string, JadwalKhususDokter|null> */
    private array $jadwalKhususCache = [];

    public function poli()
    {
        return $this->belongsTo(Poli::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function feeTindakans()
    {
        return $this->hasMany(FeeDokterTindakan::class);
    }

    public function jadwalKhusus()
    {
        return $this->hasMany(JadwalKhususDokter::class);
    }

    /** Jadwal khusus yang berlaku pada tanggal tertentu (yang terakhir dibuat bila bertumpuk). */
    public function jadwalKhususPada(Carbon $tanggal): ?JadwalKhususDokter
    {
        $kunci = $tanggal->toDateString();
        if (! array_key_exists($kunci, $this->jadwalKhususCache)) {
            $this->jadwalKhususCache[$kunci] = $this->jadwalKhusus()->pada($tanggal)->with('pengganti')->latest('id')->first();
        }

        return $this->jadwalKhususCache[$kunci];
    }

    public function hadirPada(Carbon $tanggal): bool
    {
        return ! $this->jadwalKhususPada($tanggal)?->tidakHadir();
    }

    /**
     * Hari praktik menurut jadwal mingguan (0 = Minggu), null bila jadwalnya belum diisi sama sekali.
     * Kolom libur nasional tidak dipakai di sini karena aplikasi tidak punya kalender libur.
     *
     * @return list<int>|null
     */
    public function hariPraktik(): ?array
    {
        if (collect(array_keys(self::HARI))->every(fn (string $hari) => blank($this->{'jadwal_'.$hari}))) {
            return null;
        }

        return collect(['minggu', 'senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu'])
            ->filter(fn (string $hari) => filled($this->{'jadwal_'.$hari}))->keys()->all();
    }

    /** Dijadwalkan praktik pada tanggal tersebut: menurut jadwal mingguan atau jam khusus. */
    public function praktikPada(Carbon $tanggal): bool
    {
        $hari = $this->hariPraktik();

        return $hari === null || in_array($tanggal->dayOfWeek, $hari, true) || $this->jadwalKhususPada($tanggal)?->jenis === 'ubah_jam';
    }

    /** Jam praktik pada tanggal tertentu: jam khusus bila ada, selain itu jam praktik biasa. */
    public function jamPraktekPada(Carbon $tanggal): ?string
    {
        $khusus = $this->jadwalKhususPada($tanggal);

        return $khusus?->jenis === 'ubah_jam' && $khusus->jam_praktek ? $khusus->jam_praktek : $this->jam_praktek;
    }

    /** Dokter pengganti yang aktif dan hadir pada tanggal tersebut, bila dokter ini tidak hadir. */
    public function penggantiPada(Carbon $tanggal): ?Dokter
    {
        $khusus = $this->jadwalKhususPada($tanggal);
        $pengganti = $khusus?->tidakHadir() ? $khusus->pengganti : null;

        return $pengganti?->is_active && $pengganti->hadirPada($tanggal) ? $pengganti : null;
    }

    /** Keterangan singkat jadwal pada tanggal tertentu untuk ditampilkan, null bila sesuai jadwal biasa. */
    public function keteranganJadwalPada(Carbon $tanggal): ?string
    {
        $khusus = $this->jadwalKhususPada($tanggal);
        if (! $khusus) {
            return null;
        }
        if (! $khusus->tidakHadir()) {
            return 'Praktik jam '.$khusus->jam_praktek;
        }
        $pengganti = $this->penggantiPada($tanggal);

        return 'Tidak hadir'.($pengganti ? ', digantikan '.$pengganti->nama : '');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
