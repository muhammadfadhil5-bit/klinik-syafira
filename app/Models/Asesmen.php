<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Asesmen awal rawat jalan terstruktur untuk kebutuhan akreditasi (standar Kemenkes: asesmen awal medis & keperawatan,
 * skrining gizi, fungsional, psikososial-spiritual, kebutuhan edukasi, perencanaan pulang, persetujuan umum).
 *
 * Setiap item dijawab dengan klik: ya/tidak, pilihan, atau isian bebas dengan saran otomatis.
 * Jawaban "ya" pada item bertipe ya/tidak dapat meminta keterangan singkat.
 */
class Asesmen extends Model
{
    use HasGlobalId, MilikOutlet;

    protected $table = 'asesmen_kunjungans';

    protected $fillable = ['outlet_id', 'kunjungan_id', 'data', 'skor_gizi', 'kelengkapan', 'user_id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Katalog asesmen: bagian → item.
     * Tipe: yt (ya/tidak, `ket` = keterangan bila ya), pilih (opsi tunggal), multi (opsi jamak), teks (bebas + `saran`).
     * `wajib` = dihitung dalam kelengkapan asesmen.
     *
     * @return array<string, array{judul: string, item: array<string, array<string, mixed>>}>
     */
    public static function katalog(): array
    {
        $normal = ['Normal', 'Tidak normal'];

        return [
            'riwayat' => ['judul' => 'Riwayat kesehatan', 'item' => [
                'rps' => ['label' => 'Riwayat penyakit sekarang', 'tipe' => 'teks', 'wajib' => true, 'saran' => ['Demam sejak 3 hari', 'Batuk berdahak 1 minggu', 'Nyeri ulu hati sejak kemarin', 'Pusing berputar', 'BAB cair > 3x/hari', 'Sesak napas saat aktivitas', 'Kontrol rutin']],
                'rpd' => ['label' => 'Riwayat penyakit dahulu', 'tipe' => 'yt', 'ket' => true, 'wajib' => true, 'saran' => ['Hipertensi', 'Diabetes melitus', 'Asma', 'Penyakit jantung', 'TB paru', 'Stroke', 'Gagal ginjal', 'Hepatitis']],
                'rpk' => ['label' => 'Riwayat penyakit keluarga', 'tipe' => 'yt', 'ket' => true, 'saran' => ['Hipertensi', 'Diabetes melitus', 'Penyakit jantung', 'Kanker', 'Asma']],
                'operasi' => ['label' => 'Riwayat operasi / rawat inap', 'tipe' => 'yt', 'ket' => true, 'saran' => ['Appendektomi', 'Sectio caesarea', 'Rawat inap DBD', 'Rawat inap tifoid']],
                'obat_rutin' => ['label' => 'Obat yang sedang dikonsumsi', 'tipe' => 'yt', 'ket' => true, 'saran' => ['Amlodipin 5 mg', 'Metformin 500 mg', 'Captopril 25 mg', 'Glibenklamid 5 mg', 'Salbutamol inhaler']],
                'alergi' => ['label' => 'Riwayat alergi', 'tipe' => 'yt', 'ket' => true, 'wajib' => true, 'saran' => ['Amoksisilin', 'Penisilin', 'Sulfa', 'Ibuprofen', 'Seafood', 'Debu']],
                'merokok' => ['label' => 'Merokok', 'tipe' => 'pilih', 'opsi' => ['Tidak', 'Ya', 'Mantan perokok']],
                'alkohol' => ['label' => 'Konsumsi alkohol', 'tipe' => 'yt'],
                'haid' => ['label' => 'Hari pertama haid terakhir / hamil', 'tipe' => 'teks', 'khusus' => 'P', 'saran' => ['Tidak hamil', 'Hamil trimester I', 'Hamil trimester II', 'Hamil trimester III', 'Menopause']],
            ]],
            'psikososial' => ['judul' => 'Psikologis, sosial, ekonomi & spiritual', 'item' => [
                'psikologis' => ['label' => 'Status psikologis', 'tipe' => 'multi', 'wajib' => true, 'ket' => true, 'opsi' => ['Tidak ada kelainan', 'Cemas', 'Takut', 'Marah', 'Sedih', 'Lain-lain', 'Kecenderungan bunuh diri'], 'opsi_lama' => ['Tenang']],
                'mental' => ['label' => 'Status mental', 'tipe' => 'pilih', 'wajib' => true, 'opsi' => ['Sadar & orientasi baik', 'Ada masalah perilaku', 'Perilaku kekerasan']],
                'tinggal' => ['label' => 'Tinggal bersama', 'tipe' => 'pilih', 'opsi' => ['Keluarga', 'Sendiri', 'Panti / asrama', 'Lainnya']],
                'hubungan_keluarga' => ['label' => 'Hubungan dengan keluarga', 'tipe' => 'pilih', 'opsi' => ['Baik', 'Tidak baik']],
                'pekerjaan' => ['label' => 'Pekerjaan', 'tipe' => 'teks', 'saran' => ['Karyawan swasta', 'PNS', 'Wiraswasta', 'Ibu rumah tangga', 'Pelajar / mahasiswa', 'Petani', 'Buruh', 'Tidak bekerja', 'Pensiunan']],
                'hambatan_ekonomi' => ['label' => 'Hambatan ekonomi untuk berobat', 'tipe' => 'yt'],
                'ibadah' => ['label' => 'Kebutuhan ibadah / nilai kepercayaan khusus', 'tipe' => 'yt', 'ket' => true, 'wajib' => true, 'saran' => ['Butuh waktu sholat', 'Menolak transfusi darah', 'Obat harus halal', 'Pemeriksa sesama jenis']],
            ]],
            'fungsional' => ['judul' => 'Status fungsional', 'item' => [
                'aktivitas' => ['label' => 'Aktivitas sehari-hari', 'tipe' => 'pilih', 'wajib' => true, 'opsi' => ['Mandiri', 'Perlu bantuan sebagian', 'Ketergantungan total']],
                'alat_bantu' => ['label' => 'Alat bantu', 'tipe' => 'multi', 'opsi' => ['Tidak ada', 'Tongkat', 'Kursi roda', 'Walker', 'Kacamata', 'Alat bantu dengar', 'Gigi palsu']],
                'cacat' => ['label' => 'Cacat tubuh', 'tipe' => 'yt', 'ket' => true],
            ]],
            'gizi' => ['judul' => 'Skrining gizi (MST)', 'item' => [
                'bb_turun' => ['label' => 'Berat badan turun tanpa disengaja dalam 6 bulan terakhir', 'tipe' => 'pilih', 'wajib' => true, 'opsi' => ['Tidak' => 0, 'Tidak yakin' => 2, '1–5 kg' => 1, '6–10 kg' => 2, '11–15 kg' => 3, '> 15 kg' => 4]],
                'nafsu_makan' => ['label' => 'Asupan makan berkurang karena nafsu makan menurun', 'tipe' => 'pilih', 'wajib' => true, 'opsi' => ['Tidak' => 0, 'Ya' => 1]],
                'diagnosis_khusus' => ['label' => 'Kondisi khusus (DM, ginjal, kanker, imunitas turun, geriatri)', 'tipe' => 'yt', 'ket' => true],
            ]],
            'fisik' => ['judul' => 'Pemeriksaan fisik', 'item' => [
                'keadaan_umum' => ['label' => 'Keadaan umum', 'tipe' => 'pilih', 'wajib' => true, 'opsi' => ['Baik', 'Sedang', 'Lemah', 'Buruk']],
                'kesadaran' => ['label' => 'Kesadaran', 'tipe' => 'pilih', 'wajib' => true, 'opsi' => array_keys(config('satusehat_kesadaran')), 'opsi_lama' => ['Compos mentis', 'Apatis', 'Somnolen', 'Sopor', 'Koma']],
                'kepala' => ['label' => 'Kepala', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Konjungtiva anemis', 'Sklera ikterik', 'Faring hiperemis', 'Tonsil membesar T2/T2']],
                'leher' => ['label' => 'Leher', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Pembesaran KGB leher', 'Pembesaran tiroid', 'Kaku kuduk']],
                'thoraks' => ['label' => 'Thoraks (jantung & paru)', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Ronkhi basah kasar', 'Wheezing', 'Murmur sistolik', 'Vesikuler menurun']],
                'abdomen' => ['label' => 'Abdomen', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Nyeri tekan epigastrium', 'Nyeri tekan McBurney', 'Bising usus meningkat', 'Hepatomegali', 'Distensi']],
                'lengan_atas' => ['label' => 'Lengan atas', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Edema', 'Nyeri', 'Luka terbuka']],
                'lengan_bawah' => ['label' => 'Lengan bawah', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Edema', 'Nyeri', 'Luka terbuka']],
                'tungkai_atas' => ['label' => 'Tungkai atas', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Edema', 'Nyeri', 'Luka terbuka']],
                'tungkai_bawah' => ['label' => 'Tungkai bawah', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Edema tungkai', 'Akral dingin', 'CRT > 2 detik']],
                'kulit' => ['label' => 'Kulit', 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Ruam makulopapular', 'Turgor menurun', 'Ptekie', 'Pruritus']],
                'ekstremitas' => ['label' => 'Ekstremitas', 'lama' => true, 'tipe' => 'pilih', 'opsi' => $normal, 'ket' => true, 'saran' => ['Akral dingin', 'Edema tungkai', 'CRT > 2 detik', 'Luka terbuka']],
            ]],
            'edukasi' => ['judul' => 'Kebutuhan edukasi', 'item' => [
                'bahasa' => ['label' => 'Bahasa sehari-hari', 'tipe' => 'teks', 'saran' => ['Indonesia', 'Sunda', 'Jawa', 'Betawi', 'Inggris']],
                'penerjemah' => ['label' => 'Perlu penerjemah / bahasa isyarat', 'tipe' => 'yt'],
                'hambatan' => ['label' => 'Hambatan belajar', 'tipe' => 'multi', 'wajib' => true, 'opsi' => ['Tidak ada', 'Pendengaran', 'Penglihatan', 'Kognitif', 'Bahasa', 'Emosional', 'Fisik lemah']],
                'kebutuhan' => ['label' => 'Kebutuhan edukasi', 'tipe' => 'multi', 'wajib' => true, 'opsi' => ['Diagnosis & penyakit', 'Obat-obatan', 'Diet / nutrisi', 'Rehabilitasi', 'Manajemen nyeri', 'Pencegahan infeksi', 'Tanda bahaya', 'Risiko tindakan', 'Komplikasi', 'Prognosis', 'Alternatif tindakan dan risikonya']],
                'penerima' => ['label' => 'Edukasi diberikan kepada', 'tipe' => 'pilih', 'opsi' => ['Pasien', 'Keluarga', 'Pasien & keluarga']],
                'diberikan' => ['label' => 'Edukasi sudah diberikan', 'tipe' => 'yt'],
            ]],
            'rencana' => ['judul' => 'Rencana pulang & persetujuan', 'item' => [
                'perlu_rencana' => ['label' => 'Perlu perencanaan pulang khusus (lansia, kronis, ketergantungan)', 'tipe' => 'yt', 'ket' => true, 'saran' => ['Perlu pendamping saat pulang', 'Rujuk home care', 'Kontrol rutin prolanis']],
                'general_consent' => ['label' => 'Persetujuan umum (general consent) ditandatangani', 'tipe' => 'yt', 'wajib' => true],
                'hak_kewajiban' => ['label' => 'Pasien sudah dijelaskan hak & kewajiban', 'tipe' => 'yt', 'wajib' => true],
            ]],
        ];
    }

    /**
     * Bersihkan isian form sesuai katalog: buang kunci tak dikenal & opsi di luar daftar.
     *
     * @param  array<string, mixed>  $isian
     * @return array<string, array<string, mixed>>
     */
    public static function bersihkan(array $isian): array
    {
        $hasil = [];
        foreach (self::katalog() as $bagian => $def) {
            foreach ($def['item'] as $kode => $item) {
                $nilai = $isian[$bagian][$kode] ?? null;
                $ket = trim((string) ($isian[$bagian][$kode.'_ket'] ?? '')) ?: null;
                $opsi = isset($item['opsi']) ? (array_is_list($item['opsi']) ? $item['opsi'] : array_keys($item['opsi'])) : [];
                $opsi = [...$opsi, ...($item['opsi_lama'] ?? [])]; // nilai lama tetap dikenali, tidak lagi ditawarkan
                $nilai = match ($item['tipe']) {
                    'yt' => in_array($nilai, ['ya', 'tidak'], true) ? $nilai : null,
                    'pilih' => in_array($nilai, $opsi, true) ? $nilai : null,
                    'multi' => array_values(array_intersect((array) $nilai, $opsi)) ?: null,
                    default => mb_substr(trim((string) $nilai), 0, 500) ?: null,
                };
                if ($nilai !== null) {
                    $hasil[$bagian][$kode] = $nilai;
                }
                if ($ket !== null && ($item['ket'] ?? false)) {
                    $hasil[$bagian][$kode.'_ket'] = mb_substr($ket, 0, array_key_exists($kode, self::DAFTAR_KODE) ? 1000 : 300);
                }
            }
        }

        $kode = self::bersihkanKode((array) ($isian['kode'] ?? []), $hasil['riwayat'] ?? []);

        // Nama pilihan berkode ikut tercatat di keterangan, supaya terbaca di resume & cetakan
        foreach ($kode as $item => $baris) {
            $teks = array_filter(array_map('trim', explode(';', $hasil['riwayat'][$item.'_ket'] ?? '')));
            $hasil['riwayat'][$item.'_ket'] = mb_substr(implode('; ', array_unique([...$teks, ...array_column($baris, 'label')])), 0, 1000);
        }

        return $hasil + ($kode ? ['kode' => $kode] : []);
    }

    /** Daftar resmi untuk isian riwayat berkode (obat memakai pencarian KFA). */
    public const DAFTAR_KODE = ['rpd' => 'snomed_riwayat', 'rpk' => 'snomed_riwayat_keluarga', 'obat_rutin' => null];

    /**
     * Kode SATUSEHAT untuk riwayat; hanya disimpan bila jawabannya "ya". Nama SNOMED diambil dari daftar resmi.
     *
     * @return array<string, list<array<string, string>>>
     */
    private static function bersihkanKode(array $isian, array $riwayat): array
    {
        $hasil = [];
        foreach (self::DAFTAR_KODE as $item => $daftar) {
            if (($riwayat[$item] ?? null) !== 'ya') {
                continue;
            }
            foreach (array_slice(array_values((array) ($isian[$item] ?? [])), 0, 20) as $baris) {
                $kode = (string) ($baris['kode'] ?? '');
                $nama = $daftar ? config("$daftar.$kode") : (preg_match('/^9[23]\d{6}$/', $kode) ? mb_substr(trim((string) ($baris['nama'] ?? '')), 0, 200) : null);
                if (! $nama) {
                    continue;
                }
                $hasil[$item][$kode] = ['kode' => $kode, 'nama' => $nama, 'label' => config("snomed_riwayat_id.$item.$kode", $nama)]
                    + ($item === 'rpd' ? ['status' => ($baris['status'] ?? '') === 'inactive' ? 'inactive' : 'active'] : []);
            }
            if (isset($hasil[$item])) {
                $hasil[$item] = array_values($hasil[$item]);
            }
        }

        return $hasil;
    }

    /** Skor Malnutrition Screening Tool (≥ 2 = berisiko malnutrisi). */
    public static function skorGizi(array $data): ?int
    {
        $gizi = self::katalog()['gizi']['item'];
        $bb = $data['gizi']['bb_turun'] ?? null;
        $makan = $data['gizi']['nafsu_makan'] ?? null;
        if ($bb === null && $makan === null) {
            return null;
        }

        return (int) ($gizi['bb_turun']['opsi'][$bb] ?? 0) + (int) ($gizi['nafsu_makan']['opsi'][$makan] ?? 0);
    }

    /** Persentase item wajib yang terisi (item khusus jenis kelamin dilewati). */
    public static function kelengkapan(array $data): int
    {
        $wajib = collect(self::katalog())->flatMap(fn ($def, $bagian) => collect($def['item'])->filter(fn ($i) => $i['wajib'] ?? false)->keys()->map(fn ($k) => [$bagian, $k]));

        return $wajib->isEmpty() ? 100 : (int) round($wajib->filter(fn ($bk) => ! empty($data[$bk[0]][$bk[1]]))->count() / $wajib->count() * 100);
    }

    public function risikoGizi(): bool
    {
        return $this->skor_gizi !== null && $this->skor_gizi >= 2;
    }

    /** Item yang perlu perhatian (ditampilkan sebagai penanda di ringkasan & cetakan). */
    public function temuan(): array
    {
        $d = $this->data ?? [];
        $t = [];
        if (($d['riwayat']['alergi'] ?? null) === 'ya') {
            $t[] = 'Alergi: '.($d['riwayat']['alergi_ket'] ?? 'ya');
        }
        if ($this->risikoGizi()) {
            $t[] = "Risiko malnutrisi (MST {$this->skor_gizi})";
        }
        if (in_array('Kecenderungan bunuh diri', $d['psikososial']['psikologis'] ?? [], true)) {
            $t[] = 'Kecenderungan bunuh diri';
        }
        if (($d['psikososial']['ibadah'] ?? null) === 'ya') {
            $t[] = 'Kebutuhan spiritual: '.($d['psikososial']['ibadah_ket'] ?? 'ya');
        }
        if (($d['edukasi']['penerjemah'] ?? null) === 'ya') {
            $t[] = 'Perlu penerjemah';
        }
        if (($d['fungsional']['aktivitas'] ?? 'Mandiri') !== 'Mandiri') {
            $t[] = 'Fungsional: '.$d['fungsional']['aktivitas'];
        }

        return $t;
    }

    /** Teks satu baris untuk sebuah jawaban (dipakai di resume & cetakan). */
    public static function teksJawaban(array $item, mixed $nilai, ?string $ket): string
    {
        $teks = match (true) {
            is_array($nilai) => implode(', ', $nilai),
            $nilai === 'ya' => 'Ya',
            $nilai === 'tidak' => 'Tidak',
            default => (string) $nilai,
        };

        return $ket ? ($teks !== '' ? "$teks — $ket" : $ket) : $teks;
    }
}
