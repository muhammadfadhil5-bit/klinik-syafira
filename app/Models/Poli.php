<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

class Poli extends Model
{
    use Concerns\PunyaIdSatuSehat;

    public function kolomIdSatuSehat(): string
    {
        return 'ss_location_id';
    }

    use HasGlobalId, MilikOutlet;

    protected $fillable = ['outlet_id', 'kode', 'nama', 'warna', 'odontogram', 'imunisasi', 'eksekutif', 'igd', 'vk', 'fisio', 'mcu', 'ambulans', 'persen_eksekutif', 'biaya_layanan', 'kd_poli_bpjs', 'ss_location_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'odontogram' => 'boolean', 'eksekutif' => 'boolean', 'igd' => 'boolean', 'vk' => 'boolean', 'fisio' => 'boolean', 'mcu' => 'boolean', 'ambulans' => 'boolean', 'persen_eksekutif' => 'decimal:2', 'biaya_layanan' => 'decimal:2'];

    public function dokters()
    {
        return $this->hasMany(Dokter::class);
    }

    public function kunjungans()
    {
        return $this->hasMany(Kunjungan::class);
    }

    /**
     * Semua poli rawat jalan yang aktif, tanpa IGD dan unit penunjang (VK, fisioterapi, MCU, ambulans).
     * Berbeda dari scopeTersedia: tidak bergantung pada layanan yang dinyalakan di outlet.
     */
    public function scopeRawatJalan($q)
    {
        return $q->active()->where('igd', false)->where('vk', false)->where('fisio', false)->where('mcu', false)->where('ambulans', false);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /**
     * Layanan outlet yang wajib aktif agar poli ini bisa dipakai (kosong untuk poli umum).
     *
     * @return list<string>
     */
    public function layananWajib(): array
    {
        return array_keys(array_filter([
            'poli_eksekutif' => (bool) $this->eksekutif,
            'gigi' => (bool) $this->odontogram,
            'imunisasi' => (bool) $this->imunisasi,
            'igd' => (bool) $this->igd,
            'persalinan' => (bool) $this->vk,
            'fisioterapi' => (bool) $this->fisio,
            'mcu' => (bool) $this->mcu,
            'ambulans' => (bool) $this->ambulans,
        ]));
    }

    /** Unit IGD outlet aktif; dibuat otomatis (kode IGD) bila belum ada dan $buat = true. */
    public static function unitIgd(bool $buat = false): ?self
    {
        $unit = static::where('igd', true)->orderByDesc('is_active')->orderBy('id')->first();
        if ($unit || ! $buat) {
            return $unit;
        }
        $kode = static::where('kode', 'IGD')->exists() ? 'GD' : 'IGD';

        return static::create(['kode' => $kode, 'nama' => 'IGD', 'warna' => 'rose', 'igd' => true, 'is_active' => true]);
    }

    /** Unit ruang bersalin (VK) outlet aktif; dibuat otomatis (kode VK) bila belum ada dan $buat = true. */
    public static function unitVk(bool $buat = false): ?self
    {
        $unit = static::where('vk', true)->orderByDesc('is_active')->orderBy('id')->first();
        if ($unit || ! $buat) {
            return $unit;
        }
        $kode = static::where('kode', 'VK')->exists() ? 'BS' : 'VK';

        return static::create(['kode' => $kode, 'nama' => 'Ruang Bersalin (VK)', 'warna' => 'violet', 'vk' => true, 'is_active' => true]);
    }

    /** Unit fisioterapi outlet aktif; dibuat otomatis (kode FT) bila belum ada dan $buat = true. */
    public static function unitFisio(bool $buat = false): ?self
    {
        $unit = static::where('fisio', true)->orderByDesc('is_active')->orderBy('id')->first();
        if ($unit || ! $buat) {
            return $unit;
        }
        $kode = static::where('kode', 'FT')->exists() ? 'RM' : 'FT';

        return static::create(['kode' => $kode, 'nama' => 'Fisioterapi', 'warna' => 'emerald', 'fisio' => true, 'is_active' => true]);
    }

    /** Unit medical check-up outlet aktif; dibuat otomatis (kode MCU) bila belum ada dan $buat = true. */
    public static function unitMcu(bool $buat = false): ?self
    {
        $unit = static::where('mcu', true)->orderByDesc('is_active')->orderBy('id')->first();
        if ($unit || ! $buat) {
            return $unit;
        }
        $kode = static::where('kode', 'MCU')->exists() ? 'CU' : 'MCU';

        return static::create(['kode' => $kode, 'nama' => 'Medical Check-up', 'warna' => 'indigo', 'mcu' => true, 'is_active' => true]);
    }

    /** Unit ambulans outlet aktif (tempat tagihan layanan ambulans); dibuat otomatis (kode AMB) bila belum ada dan $buat = true. */
    public static function unitAmbulans(bool $buat = false): ?self
    {
        $unit = static::where('ambulans', true)->orderByDesc('is_active')->orderBy('id')->first();
        if ($unit || ! $buat) {
            return $unit;
        }
        $kode = static::where('kode', 'AMB')->exists() ? 'AB' : 'AMB';

        return static::create(['kode' => $kode, 'nama' => 'Ambulans', 'warna' => 'orange', 'ambulans' => true, 'is_active' => true]);
    }

    /** Poli aktif yang layanannya tersedia di outlet aktif (eksekutif, gigi, imunisasi mengikuti centang layanan outlet). */
    public function scopeTersedia($q)
    {
        $outlet = Outlet::aktif();

        return $q->active()
            ->when(! $outlet->punyaLayanan('poli_eksekutif'), fn ($w) => $w->where('eksekutif', false))
            ->when(! $outlet->punyaLayanan('gigi'), fn ($w) => $w->where('odontogram', false))
            ->when(! $outlet->punyaLayanan('imunisasi'), fn ($w) => $w->where('imunisasi', false))
            ->where('igd', false)->where('vk', false)->where('fisio', false)->where('mcu', false)->where('ambulans', false); // pasien IGD, persalinan, fisioterapi, MCU & ambulans didaftarkan lewat menunya sendiri (tanpa jam praktek, kuota & booking)
    }
}
