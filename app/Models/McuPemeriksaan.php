<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use App\Models\Concerns\MilikOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lembar medical check-up satu peserta: anamnesis, pemeriksaan fisik, hasil penunjang (dari order lab/radiologi paket),
 * kesimpulan kelaikan & saran. Setelah divalidasi dokter, lembar terkunci dan menjadi rekam medis kunjungan.
 */
class McuPemeriksaan extends Model
{
    use HasGlobalId, MilikOutlet;

    public const KEPERLUAN = ['kerja' => 'Berkala karyawan', 'pra_kerja' => 'Pra-kerja / rekrutmen', 'sekolah' => 'Sekolah / kuliah', 'haji' => 'Haji / umrah', 'sim' => 'SIM / surat sehat', 'umum' => 'Check-up pribadi'];

    /** [label, warna badge] */
    public const KATEGORI = [
        'fit' => ['Fit / laik', 'emerald'],
        'fit_catatan' => ['Fit dengan catatan', 'sky'],
        'sementara' => ['Sementara tidak fit', 'amber'],
        'tidak_fit' => ['Tidak fit', 'rose'],
    ];

    public const BUTA_WARNA = ['normal' => 'Normal', 'parsial' => 'Buta warna parsial', 'total' => 'Buta warna total'];

    /** Isian pemeriksaan fisik: [label, satuan/petunjuk]. */
    public const FISIK = [
        'tinggi' => ['Tinggi badan', 'cm'], 'berat' => ['Berat badan', 'kg'], 'lingkar_perut' => ['Lingkar perut', 'cm'],
        'td' => ['Tekanan darah', 'mmHg, mis. 120/80'], 'nadi' => ['Nadi', 'x/menit'], 'respirasi' => ['Respirasi', 'x/menit'], 'suhu' => ['Suhu', '°C'],
        'visus_od' => ['Visus OD', 'mis. 6/6'], 'visus_os' => ['Visus OS', 'mis. 6/6'], 'buta_warna' => ['Tes buta warna', ''],
        'pendengaran' => ['Pendengaran', ''], 'gigi' => ['Gigi & mulut', ''], 'tht' => ['THT', ''], 'thorax' => ['Jantung & paru', ''],
        'abdomen' => ['Abdomen', ''], 'ekstremitas' => ['Ekstremitas & tulang belakang', ''], 'kulit' => ['Kulit', ''], 'neurologis' => ['Neurologis', ''],
    ];

    public const ANAMNESIS = [
        'keluhan' => 'Keluhan saat ini', 'riwayat_penyakit' => 'Riwayat penyakit / operasi / rawat inap', 'riwayat_keluarga' => 'Riwayat penyakit keluarga',
        'obat' => 'Obat yang rutin diminum', 'merokok' => 'Merokok', 'alkohol' => 'Alkohol', 'olahraga' => 'Olahraga', 'paparan_kerja' => 'Riwayat pekerjaan & paparan (debu, bising, bahan kimia)',
    ];

    /**
     * Semua isian pilihan pemeriksaan fisik rinci (config/satusehat_fisik_rinci.php), satu baris per item dan sisi.
     *
     * @return list<array{kunci: string, kelompok: string, item: array<string, mixed>, sisi: ?string}>
     */
    public static function isianRinci(): array
    {
        $hasil = [];
        foreach (config('satusehat_fisik_rinci.kelompok') as $kelompok => $c) {
            foreach ($c['item'] as $item) {
                foreach (array_keys($item['sisi'] ?? $item['code_sisi'] ?? ['' => 1]) as $sisi) {
                    $sisi = $sisi === '' ? null : $sisi;
                    $hasil[] = ['kunci' => $kelompok.'_'.$item['kunci'].($sisi ? '_'.$sisi : ''), 'kelompok' => $kelompok, 'item' => $item, 'sisi' => $sisi];
                }
            }
        }

        return $hasil;
    }

    /**
     * Indeks Brinkman (batang per hari x lama merokok dalam tahun) dan kategorinya menurut Playbook MCU; null bila belum bisa dihitung.
     *
     * @return array{nilai: float, kategori: string, label: string}|null
     */
    public function brinkman(): ?array
    {
        $a = $this->anamnesis ?? [];
        if (! in_array($a['merokok_status'] ?? null, ['ya', 'berhenti'], true) || ! is_numeric($a['merokok_tahun'] ?? null) || ! is_numeric($a['merokok_batang'] ?? null)) {
            return null;
        }
        $nilai = (float) $a['merokok_tahun'] * (float) $a['merokok_batang'];
        $kategori = $nilai < 200 ? 'ringan' : ($nilai < 600 ? 'sedang' : 'berat');

        return ['nilai' => $nilai, 'kategori' => $kategori, 'label' => config("satusehat_mcu.brinkman.$kategori.0")];
    }

    /**
     * Teks refraksi jauh satu mata, mis. "Sph -1.5 Cyl -0.5 Axis 90"; kosong bila belum diisi.
     *
     * @param  array<string, mixed>  $rinci
     */
    public static function refraksiJauhTeks(array $rinci, string $sisi): string
    {
        return collect(['sph' => 'Sph', 'cyl' => 'Cyl', 'axis' => 'Axis'])
            ->filter(fn ($label, $bagian) => is_numeric(str_replace(',', '.', (string) ($rinci["mata_refjauh_{$sisi}_$bagian"] ?? ''))))
            ->map(fn ($label, $bagian) => $label.' '.str_replace(',', '.', (string) $rinci["mata_refjauh_{$sisi}_$bagian"]))
            ->join(' ');
    }

    /**
     * Ringkasan pemeriksaan fisik rinci untuk resume dan cetakan: label => nilai.
     *
     * @return array<string, string>
     */
    public function ringkasRinci(): array
    {
        $r = $this->fisik['rinci'] ?? [];
        $baris = [];
        foreach (self::isianRinci() as $i) {
            $label = config('satusehat_fisik_rinci.opsi.'.$i['item']['opsi'].'.'.($r[$i['kunci']] ?? '').'.0');
            if ($label) {
                $baris[config("satusehat_fisik_rinci.kelompok.{$i['kelompok']}.judul").' — '.$i['item']['label'].($i['sisi'] ? ' '.$i['sisi'] : '')] = $label;
            }
        }
        foreach (['kanan', 'kiri'] as $sisi) {
            if (filled($r["mata_tio_$sisi"] ?? null)) {
                $baris["Mata — Tekanan intraokular $sisi"] = $r["mata_tio_$sisi"].' mmHg'.(($ti = config('satusehat_fisik_rinci.opsi.tio.'.($r["mata_tioint_$sisi"] ?? '').'.0')) ? ' ('.$ti.')' : '');
            }
            if (($jauh = self::refraksiJauhTeks($r, $sisi)) !== '') {
                $baris["Mata — Refraksi jauh $sisi"] = $jauh;
            }
            if (filled($r["mata_refdekat_$sisi"] ?? null)) {
                $baris["Mata — Refraksi dekat $sisi (addisi)"] = 'Add '.$r["mata_refdekat_$sisi"];
            }
        }

        return $baris;
    }

    /** Ringkasan data pekerjaan dan pajanan untuk resume dan cetakan: label => nilai. */
    public function ringkasPekerjaan(): array
    {
        $a = $this->anamnesis ?? [];
        $baris = [];
        if ($p = config('satusehat_mcu.pendidikan.'.($a['pendidikan'] ?? '').'.0')) {
            $baris['Pendidikan terakhir'] = $p;
        }
        if (($a['status_bekerja'] ?? null) === 'bekerja') {
            $baris['Status bekerja'] = collect(['Bekerja', $this->instansi, $a['satuan_kerja'] ?? null, config('satusehat_mcu.lama_bekerja.'.($a['lama_bekerja'] ?? '').'.0')])->filter()->join(', ');
        } elseif (($a['status_bekerja'] ?? null) === 'tidak') {
            $baris['Status bekerja'] = 'Tidak bekerja';
        }
        $pilihan = fn (string $cfg, string $kunci) => config("satusehat_mcu.$cfg.".($a[$kunci] ?? '').'.0');
        if ($s = $pilihan('merokok', 'merokok_status')) {
            $baris['Status merokok'] = collect([$s, filled($a['merokok_tahun'] ?? null) ? $a['merokok_tahun'].' tahun' : null, filled($a['merokok_batang'] ?? null) ? $a['merokok_batang'].' batang/hari' : null])->filter()->join(', ');
        }
        if ($ib = $this->brinkman()) {
            $baris['Indeks Brinkman'] = $ib['nilai'].' ('.$ib['label'].')';
        }
        if ($s = $pilihan('vape', 'vape_status')) {
            $baris['Vape'] = $s;
        }
        if ($s = $pilihan('alkohol', 'alkohol_status')) {
            $baris['Konsumsi alkohol'] = $s;
        }
        if ($s = $pilihan('aktivitas', 'aktivitas_fisik')) {
            $baris['Aktivitas fisik'] = $s;
        }
        $dijawab = collect(array_keys(config('satusehat_mcu.tb')))->filter(fn ($n) => in_array($a["tb_$n"] ?? null, ['ya', 'tidak'], true));
        if ($dijawab->isNotEmpty()) {
            $ya = $dijawab->filter(fn ($n) => $a["tb_$n"] === 'ya');
            $baris['Skrining gejala TB'] = $ya->isEmpty() ? 'Semua jawaban tidak' : 'Ya pada pertanyaan nomor '.$ya->join(', ');
        }
        foreach (config('satusehat_mcu.pajanan') as $g => $c) {
            if (($a["pajanan_$g"] ?? null) === 'ya' && ! empty($a["pajanan_{$g}_opsi"])) {
                $baris['Pajanan '.strtolower($c['label'])] = collect($a["pajanan_{$g}_opsi"])->map(fn ($o) => $c['opsi'][$o][0] ?? null)->filter()->join(', ')
                    .(filled($a["pajanan_{$g}_ket"] ?? null) ? ' ('.$a["pajanan_{$g}_ket"].')' : '');
            }
        }

        return $baris;
    }

    protected $fillable = ['outlet_id', 'kunjungan_id', 'paket_id', 'keperluan', 'instansi', 'jabatan', 'anamnesis', 'fisik', 'kategori', 'temuan', 'saran',
        'hubungan_kerja', 'hubungan_kerja_catatan', 'status_kesehatan', 'diperiksa_oleh', 'divalidasi_oleh', 'divalidasi_at'];

    protected function casts(): array
    {
        return ['anamnesis' => 'array', 'fisik' => 'array', 'divalidasi_at' => 'datetime'];
    }

    public function kunjungan(): BelongsTo
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function paket(): BelongsTo
    {
        return $this->belongsTo(Tindakan::class, 'paket_id');
    }

    public function pemeriksa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diperiksa_oleh');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'divalidasi_oleh');
    }

    public function tervalidasi(): bool
    {
        return $this->divalidasi_at !== null;
    }

    /** Indeks massa tubuh beserta kategori Asia-Pasifik. @return array{nilai: float, kategori: string}|null */
    public function imt(): ?array
    {
        $tb = (float) ($this->fisik['tinggi'] ?? 0);
        $bb = (float) ($this->fisik['berat'] ?? 0);
        if ($tb < 50 || $bb <= 0) {
            return null;
        }
        $imt = round($bb / (($tb / 100) ** 2), 1);

        return ['nilai' => $imt, 'kategori' => match (true) {
            $imt < 18.5 => 'Berat badan kurang', $imt < 23 => 'Normal', $imt < 25 => 'Berat badan lebih', $imt < 30 => 'Obesitas I', default => 'Obesitas II',
        }];
    }

    /** Order lab/radiologi kunjungan MCU (tidak termasuk yang batal). */
    public function orders()
    {
        return OrderPenunjang::with(['items.tindakan', 'validator'])->where('kunjungan_id', $this->kunjungan_id)->where('status', '!=', 'batal')->get();
    }

    /** @return array{selesai: int, total: int} */
    public function progresPenunjang(): array
    {
        $orders = OrderPenunjang::where('kunjungan_id', $this->kunjungan_id)->where('status', '!=', 'batal')->pluck('status');

        return ['selesai' => $orders->filter(fn ($s) => $s === 'selesai')->count(), 'total' => $orders->count()];
    }

    public function kategoriLabel(): ?string
    {
        return self::KATEGORI[$this->kategori][0] ?? null;
    }

    public function kategoriWarna(): string
    {
        return self::KATEGORI[$this->kategori][1] ?? 'slate';
    }
}
