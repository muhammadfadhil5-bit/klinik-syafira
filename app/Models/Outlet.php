<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Outlet = satu klinik/faskes di bawah organisasi. Versi satu server cloud: semua outlet berbagi
 * satu database; outlet aktif ditentukan dari sesi pengguna (lihat middleware OutletAktif).
 */
class Outlet extends Model
{
    use HasGlobalId;

    public const JENIS = ['pratama' => 'Klinik Pratama', 'utama' => 'Klinik Utama'];

    /** Setelan operasional per outlet beserta nilai bawaan. */
    public const SETELAN = [
        'biaya_admin' => 0,
        'catatan_invoice' => 'Terima kasih atas kepercayaan Anda.',
        'jam_buka' => '08:00',
        'jam_tutup' => '21:00',
        'modul_bpjs' => true,
        'modul_satusehat' => true,
        'modul_jkn' => true,
    ];

    /** Kunci kredensial integrasi yang boleh disimpan per outlet (terenkripsi). */
    public const KREDENSIAL = [
        'bpjs' => ['mode', 'cons_id', 'secret_key', 'user_key', 'pcare_username', 'pcare_password', 'kd_aplikasi', 'jkn_username', 'jkn_password'],
        'satusehat' => ['mode', 'client_id', 'client_secret'],
    ];
    public const RAHASIA = ['secret_key', 'user_key', 'pcare_password', 'jkn_password', 'client_secret'];

    protected $fillable = ['organisasi_id', 'kode', 'nama', 'jenis_klinik', 'rawat_inap', 'kapasitas_tt', 'alamat', 'telepon', 'email',
        'kode_faskes_bpjs', 'ss_org_id', 'pengaturan', 'kredensial', 'is_active'];
    protected $hidden = ['kredensial'];
    protected $casts = ['is_active' => 'boolean', 'rawat_inap' => 'boolean', 'pengaturan' => 'array', 'kredensial' => 'encrypted:array'];

    protected static function booted(): void
    {
        static::saving(function (self $c) {
            $c->kode = strtoupper(trim((string) $c->kode));
            $c->organisasi_id ??= Organisasi::utama()->id;
            if ($c->jenis_klinik !== 'utama') $c->jenis_klinik = 'pratama';
            if (! $c->rawat_inap) $c->kapasitas_tt = null;
        });

        // Kode outlet menjadi bagian nomor RM & dokumen: tidak boleh diganti setelah ada data
        static::updating(function (self $c) {
            if ($c->isDirty('kode') && (Pasien::withoutGlobalScopes()->where('outlet_id', $c->id)->exists()
                || Kunjungan::withoutGlobalScopes()->where('outlet_id', $c->id)->exists())) {
                throw ValidationException::withMessages(['kode' => 'Kode outlet tidak dapat diubah karena sudah dipakai pada nomor rekam medis / dokumen.']);
            }
        });

        static::saved(fn (self $c) => static::$aktif?->is($c) ? static::$aktif = $c : null);
    }

    // ------------------------------------------------------------------ outlet aktif

    private static ?self $aktif = null;

    /** Outlet yang sedang dilayani (ditetapkan middleware dari sesi; CLI/seeder memakai OUTLET_KODE). */
    public static function aktif(): self
    {
        return static::$aktif ??= static::bawaan();
    }

    /** Tetapkan outlet aktif untuk sisa proses (request, job, seeder). */
    public static function pakai(self $outlet): self
    {
        return static::$aktif = $outlet;
    }

    public static function lupakanAktif(): void
    {
        static::$aktif = null;
    }

    /** Outlet bawaan: OUTLET_KODE di .env, atau outlet pertama; instalasi kosong membuat outlet A. */
    public static function bawaan(): self
    {
        $kode = config('klinik.outlet_kode', 'A');
        return static::where('kode', $kode)->first()
            ?? static::orderBy('id')->first()
            ?? static::create([
                'kode' => $kode ?: 'A',
                'nama' => Setting::get('nama_klinik', config('app.name')),
                'alamat' => Setting::get('alamat_klinik'),
                'telepon' => Setting::get('telepon_klinik'),
                'email' => Setting::get('email_klinik'),
            ]);
    }

    public function isBawaan(): bool
    {
        return $this->kode === strtoupper((string) config('klinik.outlet_kode', 'A'));
    }

    // ------------------------------------------------------------------ setelan & kredensial

    /** Nilai setelan operasional outlet (bawaan dari SETELAN / pengaturan lama). */
    public function setelan(string $key, $default = null)
    {
        $nilai = ($this->pengaturan ?? [])[$key] ?? null;
        if ($nilai !== null && $nilai !== '') return $nilai;
        return Setting::get($key, $default ?? (static::SETELAN[$key] ?? null));
    }

    public function modul(string $nama): bool
    {
        return (bool) $this->setelan('modul_'.$nama, true);
    }

    /** Kredensial tersimpan (sudah didekripsi) untuk satu layanan. */
    public function kredensialTersimpan(string $layanan): array
    {
        return array_filter(($this->kredensial ?? [])[$layanan] ?? [], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Konfigurasi integrasi efektif untuk outlet ini: config/{layanan}.php sebagai dasar (URL, timeout),
     * ditimpa kredensial outlet. Kredensial dari .env hanya berlaku untuk outlet bawaan, agar data
     * outlet lain tidak pernah terkirim memakai identitas faskes yang salah.
     */
    public function konfigurasi(string $layanan): array
    {
        $cfg = config($layanan, []);
        if (! $this->isBawaan()) {
            foreach (static::KREDENSIAL[$layanan] as $k) $cfg[$k] = $k === 'mode' ? 'simulasi' : '';
            if ($layanan === 'satusehat') $cfg['org_id'] = '';
            if ($layanan === 'bpjs') $cfg['kd_aplikasi'] = config('bpjs.kd_aplikasi', '095');
        }
        $cfg = array_merge($cfg, $this->kredensialTersimpan($layanan));
        if ($layanan === 'satusehat' && filled($this->ss_org_id)) $cfg['org_id'] = $this->ss_org_id;
        return $cfg;
    }

    /** Simpan kredensial; nilai rahasia yang dikosongkan tidak menimpa nilai lama. */
    public function simpanKredensial(array $input): void
    {
        $lama = $this->kredensial ?? [];
        foreach (static::KREDENSIAL as $layanan => $keys) {
            foreach ($keys as $k) {
                if (! array_key_exists($k, $input[$layanan] ?? [])) continue;
                $v = trim((string) $input[$layanan][$k]);
                if ($v === '' && in_array($k, static::RAHASIA, true)) continue;
                $lama[$layanan][$k] = $v;
            }
        }
        $this->kredensial = $lama;
    }

    // ------------------------------------------------------------------ identitas

    /** Identitas untuk kop surat, tiket, kwitansi, layar antrean. */
    public function identitas(): array
    {
        return ['kode' => $this->kode, 'nama' => $this->nama, 'alamat' => $this->alamat, 'telepon' => $this->telepon, 'email' => $this->email];
    }

    /** Awalan nomor dokumen, mis. "REG-A-". */
    public function awalan(string $jenis): string
    {
        return "$jenis-{$this->kode}-";
    }

    public function profilLayanan(): string
    {
        return static::JENIS[$this->jenis_klinik] ?? 'Klinik Pratama';
    }

    public function layananLabel(): string
    {
        return $this->rawat_inap ? 'Rawat jalan & rawat inap'.($this->kapasitas_tt ? " ({$this->kapasitas_tt} TT)" : '') : 'Rawat jalan';
    }

    public function organisasi() { return $this->belongsTo(Organisasi::class); }
    public function users() { return $this->belongsToMany(User::class); }
    public function pasiens() { return $this->hasMany(Pasien::class); }
    public function kunjungans() { return $this->hasMany(Kunjungan::class); }

    public function scopeActive($q) { return $q->where('is_active', true); }
}
