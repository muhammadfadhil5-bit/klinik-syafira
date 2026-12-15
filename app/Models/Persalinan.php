<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Catatan persalinan satu ibu di ruang bersalin (VK): data obstetri, tahapan kala I–IV, ringkasan persalinan & disposisi.
 *
 * Tahapan dihitung dari waktu kejadian: pembukaan lengkap (kala II), bayi lahir (kala III), plasenta lahir (kala IV),
 * kala IV dipantau ±2 jam sebelum ibu dipindah ke nifas / pulang.
 */
class Persalinan extends Model
{
    use HasGlobalId, MilikOutlet;

    /** [label, warna badge] */
    public const STATUS = [
        'kala1' => ['Kala I', 'sky'],
        'kala2' => ['Kala II', 'rose'],
        'kala3' => ['Kala III', 'orange'],
        'kala4' => ['Kala IV', 'amber'],
        'selesai' => ['Selesai', 'emerald'],
        'rujuk' => ['Dirujuk', 'slate'],
    ];

    public const CARA_DATANG = ['sendiri' => 'Datang sendiri', 'keluarga' => 'Diantar keluarga', 'ambulans' => 'Ambulans', 'rujukan' => 'Rujukan bidan / faskes lain'];

    public const JENIS = ['spontan' => 'Spontan belakang kepala', 'sungsang' => 'Spontan sungsang', 'vakum' => 'Ekstraksi vakum', 'sc' => 'Seksio sesarea'];

    /**
     * Pilihan lama (baik, komplikasi, meninggal) tetap ada; pilihan rinci sesuai Lampiran 1 Playbook INC ditambahkan
     * (config/satusehat_inc.php). "Dengan komplikasi" dan "Meninggal" tidak punya kode resmi, jadi tidak dikirim ke SATUSEHAT.
     */
    public const KEADAAN_IBU = ['baik' => 'Baik', 'komplikasi' => 'Dengan komplikasi', 'meninggal' => 'Meninggal',
        'sakit' => 'Sakit', 'perdarahan' => 'Perdarahan', 'demam' => 'Demam', 'kejang' => 'Kejang', 'lokhia' => 'Lokhia berbau', 'lain' => 'Lain-lain'];

    /** Jenis penolong: tenaga kesehatan klinik dari Lampiran 2 Playbook INC (Keluarga, Dukun, dan Lainnya tidak ditambahkan). */
    public const JENIS_PENOLONG = ['bidan' => 'Bidan', 'dokter' => 'Dokter', 'dokter_spesialis' => 'Dokter spesialis kandungan'];

    public const DISPOSISI = ['nifas' => 'Ruang nifas / rawat gabung', 'rawat_inap' => 'Rawat inap', 'pulang' => 'Pulang', 'rujuk' => 'Dirujuk', 'meninggal' => 'Meninggal'];

    /** Air ketuban di partograf: U utuh, J jernih, M mekonium, D darah, K kering. */
    public const AIR_KETUBAN = ['U' => 'Utuh', 'J' => 'Jernih', 'M' => 'Mekonium', 'D' => 'Bercampur darah', 'K' => 'Kering'];

    /** Batas waspada pemantauan kala I aktif (WHO/APN): pembukaan ≥ 1 cm per jam sejak 4 cm. */
    public const LAJU_PEMBUKAAN = 1;

    protected $fillable = ['outlet_id', 'kunjungan_id', 'masuk_at', 'cara_datang', 'rujukan_dari', 'gravida', 'para', 'abortus', 'hpht', 'hpl',
        'ketuban', 'ketuban_pecah_at', 'kala1_at', 'status', 'lengkap_at', 'lahir_at', 'plasenta_at', 'plasenta_lengkap', 'laserasi', 'perdarahan_ml',
        'jenis_persalinan', 'keadaan_ibu', 'disposisi', 'catatan', 'selesai_at', 'penolong_id', 'jenis_penolong'];

    protected function casts(): array
    {
        return ['masuk_at' => 'datetime', 'hpht' => 'date', 'hpl' => 'date', 'ketuban_pecah_at' => 'datetime', 'kala1_at' => 'datetime', 'lengkap_at' => 'datetime',
            'lahir_at' => 'datetime', 'plasenta_at' => 'datetime', 'selesai_at' => 'datetime', 'plasenta_lengkap' => 'boolean'];
    }

    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function penolong(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penolong_id');
    }

    public function observasis(): HasMany
    {
        return $this->hasMany(PersalinanObservasi::class)->orderBy('waktu');
    }

    public function bayis(): HasMany
    {
        return $this->hasMany(PersalinanBayi::class)->orderBy('urutan');
    }

    /** Hari perkiraan lahir dengan rumus Naegele (HPHT + 280 hari). */
    public static function hitungHpl(Carbon|string|null $hpht): ?Carbon
    {
        return $hpht ? Carbon::parse($hpht)->addDays(280) : null;
    }

    /** Usia kehamilan "X minggu Y hari" pada tanggal acuan (default saat masuk). */
    public function usiaKehamilan(?Carbon $acuan = null): ?string
    {
        if (! $this->hpht) {
            return null;
        }
        $hari = (int) $this->hpht->diffInDays($acuan ?? $this->masuk_at);

        return intdiv($hari, 7).' minggu'.($hari % 7 ? ' '.($hari % 7).' hari' : '');
    }

    public function gpa(): string
    {
        return "G{$this->gravida}P{$this->para}A{$this->abortus}";
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusWarna(): string
    {
        return self::STATUS[$this->status][1] ?? 'slate';
    }

    public function aktif(): bool
    {
        return in_array($this->status, ['kala1', 'kala2', 'kala3', 'kala4'], true);
    }

    /** Lama tiap kala dalam menit (null bila belum terjadi). @return array{kala2: int|null, kala3: int|null} */
    public function lamaKala(): array
    {
        return [
            'kala2' => $this->lengkap_at && $this->lahir_at ? (int) $this->lengkap_at->diffInMinutes($this->lahir_at) : null,
            'kala3' => $this->lahir_at && $this->plasenta_at ? (int) $this->plasenta_at->diffInMinutes($this->lahir_at, true) : null,
        ];
    }

    /**
     * Tanda bahaya dari observasi terakhir & lama persalinan (bahan peringatan di papan VK).
     *
     * @return list<string>
     */
    public function tandaBahaya(): array
    {
        $o = $this->relationLoaded('observasis') ? $this->observasis->last() : $this->observasis()->reorder('waktu', 'desc')->first();
        $bahaya = [];
        if ($o?->djj !== null && ($o->djj < 110 || $o->djj > 160)) {
            $bahaya[] = "DJJ {$o->djj}";
        }
        if ($o?->td_sistolik !== null && ($o->td_sistolik >= 160 || $o->td_diastolik >= 110)) {
            $bahaya[] = "TD {$o->td_sistolik}/{$o->td_diastolik}";
        }
        if ($o?->suhu !== null && (float) $o->suhu >= 38) {
            $bahaya[] = "Suhu {$o->suhu}";
        }
        if ($o?->air_ketuban === 'M' || $o?->air_ketuban === 'D') {
            $bahaya[] = 'Ketuban '.self::AIR_KETUBAN[$o->air_ketuban];
        }
        if ($this->melewatiGarisWaspada()) {
            $bahaya[] = 'Melewati garis waspada';
        }
        if ($this->status === 'kala2' && $this->lengkap_at && $this->lengkap_at->diffInMinutes(now()) > 120) {
            $bahaya[] = 'Kala II > 2 jam';
        }
        if ($this->status === 'kala3' && $this->lahir_at && $this->lahir_at->diffInMinutes(now()) > 30) {
            $bahaya[] = 'Plasenta belum lahir > 30 menit';
        }
        if ((int) $this->perdarahan_ml >= 500 || ($o?->perdarahan_ml ?? 0) >= 500) {
            $bahaya[] = 'Perdarahan ≥ 500 ml';
        }

        return $bahaya;
    }

    /**
     * Garis waspada partograf: sejak pembukaan pertama ≥ 4 cm, pembukaan diharapkan bertambah 1 cm/jam.
     * Melewati garis bila pembukaan terakhir tertinggal dari garis tersebut.
     */
    public function melewatiGarisWaspada(): bool
    {
        if ($this->status !== 'kala1') {
            return false;
        }
        $obs = ($this->relationLoaded('observasis') ? $this->observasis : $this->observasis()->get())->whereNotNull('pembukaan')->values();
        $awal = $obs->first(fn ($o) => $o->pembukaan >= 4);
        $akhir = $obs->last();
        if (! $awal || ! $akhir || $akhir->is($awal)) {
            return false;
        }
        $jam = $awal->waktu->diffInMinutes($akhir->waktu) / 60;

        return $akhir->pembukaan < min(10, $awal->pembukaan + $jam * self::LAJU_PEMBUKAAN);
    }
}
