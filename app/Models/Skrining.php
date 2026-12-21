<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;

/**
 * Skrining awal pasien di loket pendaftaran.
 *
 * Saat ini loket hanya mengisi skrining visual (kolom `visual`, lihat VISUAL). Kolom rinci di bawah
 * (gawat, batuk, risiko jatuh, nyeri, prioritas) berasal dari skrining lama dan dipertahankan untuk data historis.
 *
 * Kode terminologi mengikuti modul Pelayanan IGD SATUSEHAT (bagian Asesmen Awal & Skrining):
 *  - Risiko jatuh: Morse Fall Scale (LOINC 59461-4) untuk dewasa, Humpty Dumpty (OC000035) untuk anak.
 *  - Nyeri: Observation "Pain" (SNOMED 22253000) + skala NRS (SNOMED 1172399009) / Wong-Baker (LOINC 38221-8).
 *  - Skrining batuk: QuestionnaireResponse untuk Questionnaire Q0008.
 * Hasil skrining hanya penanda; urutan antrean tetap berdasarkan nomor.
 */
class Skrining extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $table = 'skrining_kunjungans';

    protected $fillable = ['outlet_id', 'kunjungan_id', 'visual', 'tanda_gawat', 'batuk', 'batuk_2_minggu', 'demam', 'keringat_malam', 'riwayat_wabah',
        'obat_jangka_panjang', 'bb_turun', 'ruam', 'skala_jatuh', 'skor_jatuh', 'item_jatuh', 'nyeri', 'skala_nyeri', 'skor_nyeri',
        'lokasi_nyeri', 'prioritas', 'catatan', 'user_id'];

    protected function casts(): array
    {
        return [
            'visual' => 'integer',
            'tanda_gawat' => 'array', 'item_jatuh' => 'array', 'prioritas' => 'array',
            'batuk' => 'boolean', 'batuk_2_minggu' => 'boolean', 'demam' => 'boolean', 'keringat_malam' => 'boolean',
            'riwayat_wabah' => 'boolean', 'obat_jangka_panjang' => 'boolean', 'bb_turun' => 'boolean', 'ruam' => 'boolean', 'nyeri' => 'boolean',
        ];
    }

    /**
     * Pilihan skrining visual pasien di loket. [nilai => [label, label singkat, warna]]
     *
     * @var array<int, array{0: string, 1: string, 2: string}>
     */
    public const VISUAL = [
        1 => ['Pasien stabil', 'Stabil', 'emerald'],
        2 => ['Pasien lansia, ibu hamil, anak di bawah 1 tahun, penyakit menular, pasien dialisis, pasien kemoterapi, korban tindak kekerasan dan pasien percobaan bunuh diri', 'Prioritas', 'violet'],
        3 => ['Pasien kegawatdaruratan', 'GAWAT DARURAT', 'rose'],
    ];

    /** Tanda bahaya yang mengharuskan pasien segera ditangani, bukan menunggu antrean. */
    public const TANDA_GAWAT = [
        'sesak_berat' => 'Sesak napas berat / napas berbunyi',
        'nyeri_dada' => 'Nyeri dada',
        'penurunan_kesadaran' => 'Penurunan kesadaran / tidak responsif',
        'kejang' => 'Kejang',
        'perdarahan' => 'Perdarahan hebat',
        'lemah_separuh' => 'Lemah separuh badan / bicara pelo mendadak',
        'trauma_berat' => 'Cedera / trauma berat',
    ];

    public const PRIORITAS = [
        'lansia' => 'Lansia (≥ 60 tahun)',
        'hamil' => 'Ibu hamil',
        'disabilitas' => 'Penyandang disabilitas',
        'balita' => 'Balita (< 5 tahun)',
    ];

    /**
     * Morse Fall Scale (dewasa). [kode => [label, [nilai => keterangan]]]
     *
     * @var array<string, array{0: string, 1: array<int, string>}>
     */
    public const MORSE = [
        'riwayat_jatuh' => ['Riwayat jatuh (3 bulan terakhir)', [0 => 'Tidak', 25 => 'Ya']],
        'diagnosis_sekunder' => ['Diagnosis sekunder (> 1 penyakit)', [0 => 'Tidak', 15 => 'Ya']],
        'alat_bantu' => ['Alat bantu jalan', [0 => 'Tidak ada / tirah baring / dibantu perawat', 15 => 'Kruk / tongkat / walker', 30 => 'Berpegangan pada perabot']],
        'infus' => ['Terpasang infus / akses IV', [0 => 'Tidak', 20 => 'Ya']],
        'gaya_berjalan' => ['Gaya berjalan', [0 => 'Normal / tirah baring / kursi roda', 10 => 'Lemah', 20 => 'Terganggu (sempoyongan)']],
        'status_mental' => ['Status mental', [0 => 'Menyadari kemampuan diri', 15 => 'Lupa / melebih-lebihkan kemampuan']],
    ];

    /**
     * Humpty Dumpty Scale (anak < 18 tahun). Umur & jenis kelamin diisi otomatis dari data pasien.
     *
     * @var array<string, array{0: string, 1: array<int, string>}>
     */
    public const HUMPTY_DUMPTY = [
        'diagnosis' => ['Diagnosis', [4 => 'Neurologis', 3 => 'Gangguan oksigenasi (respirasi, dehidrasi, anemia, anoreksia, sinkop)', 2 => 'Gangguan perilaku / psikiatri', 1 => 'Diagnosis lain']],
        'kognitif' => ['Gangguan kognitif', [3 => 'Tidak menyadari keterbatasan', 2 => 'Lupa keterbatasan', 1 => 'Orientasi baik']],
        'lingkungan' => ['Faktor lingkungan', [4 => 'Riwayat jatuh / bayi diletakkan di tempat tidur dewasa', 3 => 'Pasien memakai alat bantu / bayi di boks', 2 => 'Pasien di tempat tidur', 1 => 'Area rawat jalan']],
        'pembedahan' => ['Respon pembedahan / sedasi / anestesi', [3 => '≤ 24 jam', 2 => '≤ 48 jam', 1 => '> 48 jam / tidak ada']],
        'obat' => ['Penggunaan obat (sedatif, hipnotik, diuretik, narkotik, dll.)', [3 => 'Lebih dari satu obat', 2 => 'Salah satu obat', 1 => 'Obat lain / tidak ada']],
    ];

    /** Interpretasi SATUSEHAT: [skala => [[batas bawah, kode, display, label, warna], ...]] */
    public const INTERPRETASI_JATUH = [
        'morse' => [
            [45, 'OI000028', '≥ 45 (Risiko tinggi)', 'Tinggi', 'rose'],
            [25, 'OI000027', '25 - 44 (Risiko sedang)', 'Sedang', 'amber'],
            [0, 'OI000026', '0 - 24 (Risiko rendah)', 'Rendah', 'emerald'],
        ],
        'humpty_dumpty' => [
            [12, 'OI000022', '≥ 12 (Risiko tinggi)', 'Tinggi', 'rose'],
            [0, 'OI000021', '7 - 11 (Risiko rendah)', 'Rendah', 'emerald'],
        ],
    ];

    public function kunjungan()
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function petugas()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Skala risiko jatuh sesuai umur: anak < 18 tahun memakai Humpty Dumpty, dewasa memakai Morse. */
    public static function skalaJatuhUntuk(Pasien $pasien): string
    {
        // Umur tidak diketahui (data lama): diperlakukan sebagai dewasa
        return $pasien->tanggal_lahir && $pasien->tanggal_lahir->age < 18 ? 'humpty_dumpty' : 'morse';
    }

    /**
     * Hitung skor risiko jatuh dari jawaban petugas. Nilai yang tidak ada di tabel skala ditolak (dianggap 0 / nilai terendah).
     *
     * @param  array<string, int|string|null>  $jawaban
     * @return array{skala: string, skor: int, item: array<string, int>}
     */
    public static function hitungJatuh(Pasien $pasien, array $jawaban): array
    {
        $skala = self::skalaJatuhUntuk($pasien);
        $tabel = $skala === 'morse' ? self::MORSE : self::HUMPTY_DUMPTY;
        $item = [];

        foreach ($tabel as $kode => [, $pilihan]) {
            $nilai = (int) ($jawaban[$kode] ?? min(array_keys($pilihan)));
            $item[$kode] = array_key_exists($nilai, $pilihan) ? $nilai : min(array_keys($pilihan));
        }

        if ($skala === 'humpty_dumpty') {
            $umur = $pasien->tanggal_lahir->age;
            $item['umur'] = match (true) {
                $umur < 3 => 4,
                $umur < 7 => 3,
                $umur < 13 => 2,
                default => 1,
            };
            $item['jenis_kelamin'] = $pasien->jenis_kelamin === 'L' ? 2 : 1;
        }

        return ['skala' => $skala, 'skor' => array_sum($item), 'item' => $item];
    }

    /** Prioritas otomatis dari data pasien (lansia & balita) digabung dengan pilihan petugas. */
    public static function prioritasUntuk(Pasien $pasien, array $dipilih): array
    {
        $umur = $pasien->tanggal_lahir?->age;
        $otomatis = array_filter(['lansia' => $umur !== null && $umur >= 60, 'balita' => $umur !== null && $umur < 5]);
        $manual = array_intersect($dipilih, ['hamil', 'disabilitas']);

        return array_values(array_unique([...array_keys($otomatis), ...$manual]));
    }

    public function gawat(): bool
    {
        return $this->visual === 3 || ! empty($this->tanda_gawat);
    }

    /** Skrining lama berisi rincian risiko jatuh, nyeri & batuk; skrining visual tidak. */
    public function punyaRincian(): bool
    {
        return $this->skala_jatuh !== null;
    }

    /** Suspek infeksi menular saluran napas (perlu masker & dipisahkan dari ruang tunggu umum). */
    public function infeksius(): bool
    {
        return $this->batuk_2_minggu || ($this->batuk && $this->demam) || ($this->demam && $this->ruam)
            || ($this->batuk && ($this->keringat_malam || $this->bb_turun || $this->riwayat_wabah));
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} [kode, display SATUSEHAT, label, warna] */
    public function interpretasiJatuh(): array
    {
        foreach (self::INTERPRETASI_JATUH[$this->skala_jatuh] as [$batas, $kode, $display, $label, $warna]) {
            if ($this->skor_jatuh >= $batas) {
                return [$kode, $display, $label, $warna];
            }
        }

        return array_slice(end(self::INTERPRETASI_JATUH[$this->skala_jatuh]), 1);
    }

    public function risikoJatuhTinggi(): bool
    {
        return $this->punyaRincian() && $this->interpretasiJatuh()[2] === 'Tinggi';
    }

    public function nyeriBerat(): bool
    {
        return $this->nyeri && (int) $this->skor_nyeri >= 7;
    }

    /**
     * Penanda ringkas untuk daftar pendaftaran, antrean, dan halaman pemeriksaan.
     *
     * @return array<int, array{0: string, 1: string}> [label, warna]
     */
    public function penanda(): array
    {
        $tanda = [];
        if ($this->visual === 2) {
            $tanda[] = [self::VISUAL[2][1], self::VISUAL[2][2]];
        }
        if ($this->gawat()) {
            $tanda[] = ['GAWAT DARURAT', 'rose'];
        }
        if ($this->infeksius()) {
            $tanda[] = ['Suspek infeksius – beri masker', 'orange'];
        }
        if ($this->risikoJatuhTinggi()) {
            $tanda[] = ['Risiko jatuh tinggi', 'rose'];
        } elseif ($this->punyaRincian() && $this->interpretasiJatuh()[2] === 'Sedang') {
            $tanda[] = ['Risiko jatuh sedang', 'amber'];
        }
        if ($this->nyeri) {
            $tanda[] = ['Nyeri '.$this->skor_nyeri.'/10', $this->nyeriBerat() ? 'rose' : 'amber'];
        }
        foreach ($this->prioritas ?? [] as $p) {
            $tanda[] = ['Prioritas: '.explode(' (', self::PRIORITAS[$p] ?? $p)[0], 'violet'];
        }

        return $tanda;
    }
}
