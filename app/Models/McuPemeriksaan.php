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
        foreach (config('satusehat_mcu.pajanan') as $g => $c) {
            if (($a["pajanan_$g"] ?? null) === 'ya' && ! empty($a["pajanan_{$g}_opsi"])) {
                $baris['Pajanan '.strtolower($c['label'])] = collect($a["pajanan_{$g}_opsi"])->map(fn ($o) => $c['opsi'][$o][0] ?? null)->filter()->join(', ')
                    .(filled($a["pajanan_{$g}_ket"] ?? null) ? ' ('.$a["pajanan_{$g}_ket"].')' : '');
            }
        }

        return $baris;
    }

    protected $fillable = ['outlet_id', 'kunjungan_id', 'paket_id', 'keperluan', 'instansi', 'jabatan', 'anamnesis', 'fisik', 'kategori', 'temuan', 'saran',
        'diperiksa_oleh', 'divalidasi_oleh', 'divalidasi_at'];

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
