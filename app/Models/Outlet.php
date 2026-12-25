<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Outlet = satu klinik/faskes di bawah organisasi. Versi satu server cloud: semua outlet berbagi
 * satu database; outlet aktif ditentukan dari sesi pengguna (lihat middleware OutletAktif).
 */
class Outlet extends Model
{
    use HasGlobalId;

    public const JENIS = ['pratama' => 'Klinik Pratama', 'utama' => 'Klinik Utama', 'apotek' => 'Apotek'];

    /**
     * Katalog layanan outlet: [label, keterangan, grup].
     * Layanan ber-modul: rawat_inap, poli_eksekutif, gigi, imunisasi, farmasi, laboratorium, radiologi, igd, persalinan, fisioterapi, mcu, ambulans (lihat middleware "layanan").
     * Homecare, telemedisin & bedah minor. saat ini penanda layanan (profil outlet); modul transaksinya menyusul.
     */
    public const LAYANAN = [
        'rawat_jalan' => ['Rawat jalan', 'Poli umum & pemeriksaan dokter', 'Pelayanan medik'],
        'poli_eksekutif' => ['Poli eksekutif', 'Layanan VIP: tarif & jam praktek tersendiri', 'Pelayanan medik'],
        'spesialis' => ['Poli spesialis', 'Penyakit dalam, anak, obgyn, dll.', 'Pelayanan medik'],
        'gigi' => ['Gigi & mulut', 'Pemeriksaan gigi dengan odontogram', 'Pelayanan medik'],
        'kia' => ['KIA / KB', 'Kesehatan ibu & anak, keluarga berencana', 'Pelayanan medik'],
        'imunisasi' => ['Imunisasi', 'Imunisasi rutin bayi & dewasa', 'Pelayanan medik'],
        'igd' => ['IGD 24 jam', 'Gawat darurat & triase', 'Gawat darurat & rawat inap'],
        'rawat_inap' => ['Rawat inap', 'Kamar, bed, CPPT & tagihan berjalan', 'Gawat darurat & rawat inap'],
        'persalinan' => ['Persalinan / VK', 'Ruang bersalin & partus normal', 'Gawat darurat & rawat inap'],
        'tindakan_bedah' => ['Bedah minor / OK', 'Tindakan operasi kecil', 'Gawat darurat & rawat inap'],
        'farmasi' => ['Farmasi / apotek', 'Resep, stok & penyerahan obat', 'Penunjang'],
        'pos' => ['Penjualan bebas (POS)', 'Kasir apotek untuk pembeli umum tanpa resep', 'Penunjang'],
        'laboratorium' => ['Laboratorium', 'Pemeriksaan laboratorium klinik', 'Penunjang'],
        'radiologi' => ['Radiologi', 'Rontgen / USG', 'Penunjang'],
        'fisioterapi' => ['Fisioterapi', 'Rehabilitasi medik', 'Penunjang'],
        'ambulans' => ['Ambulans', 'Antar-jemput & rujukan pasien', 'Penunjang'],
        'mcu' => ['Medical check-up', 'Paket MCU perorangan & perusahaan', 'Penunjang'],
        'homecare' => ['Home care', 'Kunjungan & perawatan di rumah', 'Penunjang'],
        'telemedisin' => ['Telemedisin', 'Konsultasi daring', 'Penunjang'],
    ];

    /** Paket bawaan saat memilih jenis klinik (tetap bisa diubah per centang). */
    public const PAKET_LAYANAN = [
        'pratama' => ['rawat_jalan', 'gigi', 'kia', 'imunisasi', 'farmasi', 'laboratorium'],
        'utama' => ['rawat_jalan', 'poli_eksekutif', 'spesialis', 'gigi', 'kia', 'imunisasi', 'igd', 'rawat_inap', 'farmasi', 'laboratorium', 'radiologi', 'fisioterapi', 'mcu'],
        'apotek' => ['farmasi', 'pos'],
    ];

    /** Setelan operasional per outlet beserta nilai bawaan. */
    public const SETELAN = [
        'biaya_admin' => 0,
        'catatan_invoice' => 'Terima kasih atas kepercayaan Anda.',
        'jam_buka' => '08:00',
        'jam_tutup' => '21:00',
        'modul_bpjs' => true,
        'modul_antrol' => true,
        'modul_satusehat' => true,
        'modul_jkn' => true,
        'modul_booking' => true,
        'asesmen_wajib' => true,
        'booking_maks_hari' => 14,
        'hibrid' => false,
        'markup_apotek' => 0,
    ];

    /** Kunci kredensial integrasi yang boleh disimpan per outlet (terenkripsi). */
    public const KREDENSIAL = [
        'bpjs' => ['mode', 'cons_id', 'secret_key', 'user_key', 'antrol_user_key', 'pcare_username', 'pcare_password', 'kd_aplikasi', 'jkn_username', 'jkn_password', 'pcare_url', 'antrol_url'],
        'satusehat' => ['mode', 'client_id', 'client_secret'],
    ];

    public const RAHASIA = ['secret_key', 'user_key', 'antrol_user_key', 'pcare_password', 'jkn_password', 'client_secret'];

    protected $fillable = ['organisasi_id', 'kode', 'nama', 'jenis_klinik', 'rawat_inap', 'kapasitas_tt', 'layanan', 'alamat', 'telepon', 'email',
        'kode_faskes_bpjs', 'ss_org_id', 'logo_path', 'pengaturan', 'kredensial', 'is_active'];

    protected $hidden = ['kredensial', 'sinkron_token'];

    protected $casts = ['is_active' => 'boolean', 'rawat_inap' => 'boolean', 'layanan' => 'array', 'pengaturan' => 'array', 'kredensial' => 'encrypted:array', 'sinkron_token_at' => 'datetime', 'sinkron_kontak_at' => 'datetime', 'sinkron_terima_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (self $c) {
            $c->kode = strtoupper(trim((string) $c->kode));
            $c->organisasi_id ??= Organisasi::utama()->id;
            if (! array_key_exists((string) $c->jenis_klinik, static::JENIS)) {
                $c->jenis_klinik = 'pratama';
            }
            // Layanan "rawat_inap" & kolom rawat_inap selalu sinkron (kolom dipakai banyak modul lama)
            $layanan = collect($c->layanan ?? static::PAKET_LAYANAN[$c->jenis_klinik])->intersect(array_keys(static::LAYANAN));
            if ($c->layanan === null || ($c->isDirty('rawat_inap') && ! $c->isDirty('layanan'))) {
                $layanan = $c->rawat_inap ? $layanan->push('rawat_inap') : $layanan->reject(fn ($l) => $l === 'rawat_inap');
            }
            $c->layanan = $layanan->unique()->values()->all();
            $c->rawat_inap = in_array('rawat_inap', $c->layanan, true);
            if (! $c->rawat_inap) {
                $c->kapasitas_tt = null;
            }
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
        if ($nilai !== null && $nilai !== '') {
            return $nilai;
        }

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
            foreach (static::KREDENSIAL[$layanan] as $k) {
                $cfg[$k] = $k === 'mode' ? 'simulasi' : '';
            }
            if ($layanan === 'satusehat') {
                $cfg['org_id'] = '';
            }
            if ($layanan === 'bpjs') {
                $cfg['kd_aplikasi'] = config('bpjs.kd_aplikasi', '095');
            }
        }
        $cfg = array_merge($cfg, $this->kredensialTersimpan($layanan));
        if ($layanan === 'satusehat' && filled($this->ss_org_id)) {
            $cfg['org_id'] = $this->ss_org_id;
        }

        return $cfg;
    }

    /** Simpan kredensial; nilai rahasia yang dikosongkan tidak menimpa nilai lama. */
    public function simpanKredensial(array $input): void
    {
        $lama = $this->kredensial ?? [];
        foreach (static::KREDENSIAL as $layanan => $keys) {
            foreach ($keys as $k) {
                if (! array_key_exists($k, $input[$layanan] ?? [])) {
                    continue;
                }
                $v = trim((string) $input[$layanan][$k]);
                if ($v === '' && in_array($k, static::RAHASIA, true)) {
                    continue;
                }
                $lama[$layanan][$k] = $v;
            }
        }
        $this->kredensial = $lama;
    }

    // ------------------------------------------------------------------ hibrid cloud

    /** Outlet memakai server lokal yang tetap melayani saat cloud bermasalah dan menyinkronkan datanya ke pusat. */
    public function isHibrid(): bool
    {
        return (bool) (($this->pengaturan ?? [])['hibrid'] ?? false);
    }

    /** Buat token koneksi server lokal → pusat. Hanya hash yang disimpan; teks asli ditampilkan sekali. */
    public function buatTokenSinkron(): string
    {
        $token = $this->kode.'.'.Str::random(48);
        $this->forceFill(['sinkron_token' => hash('sha256', $token), 'sinkron_token_at' => now()])->save();

        return $token;
    }

    public function cocokTokenSinkron(?string $token): bool
    {
        return filled($token) && filled($this->sinkron_token) && hash_equals($this->sinkron_token, hash('sha256', $token));
    }

    // ------------------------------------------------------------------ identitas

    /** Identitas untuk kop surat, tiket, kwitansi, layar antrean. */
    public function identitas(): array
    {
        return ['kode' => $this->kode, 'nama' => $this->nama, 'alamat' => $this->alamat, 'telepon' => $this->telepon, 'email' => $this->email, 'logo' => $this->logoUrl()];
    }

    /**
     * Bentuk kwitansi kasir. Bawaannya sama dengan kwitansi sebelum bisa diatur.
     *
     * @return array{kertas: string, judul: string, logo: bool, kop: string, catatan: string, penanda: string}
     */
    public function kwitansi(): array
    {
        return [
            'kertas' => (string) $this->setelan('kwitansi_kertas', 'A4'),
            'judul' => (string) $this->setelan('kwitansi_judul', 'KWITANSI'),
            'logo' => (bool) $this->setelan('kwitansi_logo', true),
            'kop' => (string) $this->setelan('kwitansi_kop', ''),
            'catatan' => (string) $this->setelan('catatan_invoice'),
            'penanda' => (string) $this->setelan('kwitansi_penanda', 'Kasir'),
        ];
    }

    /** URL logo outlet (versi ikut waktu ubah agar cache browser diperbarui), null bila belum diunggah. */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? route('outlet.logo', ['outlet' => $this->uuid, 'v' => $this->updated_at?->timestamp]) : null;
    }

    /** Teks jam operasional untuk halaman publik; 00:00–23:59 berarti buka sepanjang hari. */
    public function jamOperasional(): string
    {
        $buka = $this->setelan('jam_buka', '08:00');
        $tutup = $this->setelan('jam_tutup', '21:00');

        return $buka === '00:00' && $tutup === '23:59' ? 'Buka 24 jam' : "Buka {$buka}–{$tutup}";
    }

    /** Logo berbentuk memanjang (sudah memuat nama klinik) ditampilkan utuh, bukan dalam kotak. */
    public function logoMelebar(): bool
    {
        $disk = Storage::disk('local');
        if (! $this->logo_path || ! $disk->exists($this->logo_path)) {
            return false;
        }
        $ukuran = @getimagesize($disk->path($this->logo_path));

        return $ukuran && $ukuran[0] > $ukuran[1] * 1.6;
    }

    /** Awalan nomor dokumen, mis. "REG-A-". */
    public function awalan(string $jenis): string
    {
        return "$jenis-{$this->kode}-";
    }

    /** Outlet apotek: menjual obat bebas (POS) dan memasok obat ke outlet klinik. */
    public function isApotek(): bool
    {
        return $this->jenis_klinik === 'apotek';
    }

    /** Markup harga obat dari apotek ke outlet klinik (persen dari HPP), ditetapkan pusat di setelan outlet apotek. */
    public function markupApotek(): float
    {
        return max(0, (float) $this->setelan('markup_apotek', 0));
    }

    public function profilLayanan(): string
    {
        return static::JENIS[$this->jenis_klinik] ?? 'Klinik Pratama';
    }

    /** Apakah outlet menyediakan layanan tertentu (lihat LAYANAN). */
    public function punyaLayanan(string $kode): bool
    {
        return in_array($kode, $this->layanan ?? [], true);
    }

    public function layananLabel(): string
    {
        $label = collect($this->layanan ?? [])->map(fn ($k) => static::LAYANAN[$k][0] ?? null)->filter();
        if ($label->isEmpty()) {
            return 'Rawat jalan';
        }
        $teks = $label->take(3)->implode(', ').($label->count() > 3 ? ' +'.($label->count() - 3).' layanan' : '');

        return $teks.($this->rawat_inap && $this->kapasitas_tt ? " ({$this->kapasitas_tt} TT)" : '');
    }

    public function organisasi()
    {
        return $this->belongsTo(Organisasi::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function pasiens()
    {
        return $this->hasMany(Pasien::class);
    }

    public function kunjungans()
    {
        return $this->hasMany(Kunjungan::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
