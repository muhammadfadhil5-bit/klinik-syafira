<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Imunisasi extends Model
{
    use HasGlobalId;

    protected $fillable = ['kunjungan_id', 'pasien_id', 'vaksin_id', 'dosis_ke', 'program', 'no_batch', 'kedaluwarsa', 'rute', 'lokasi', 'catatan', 'user_id'];

    protected $casts = ['kedaluwarsa' => 'date'];

    public const PROGRAM = ['rutin' => 'Imunisasi rutin dasar', 'lanjutan' => 'Imunisasi rutin lanjutan', 'bias' => 'BIAS (anak sekolah)',
        'catch_up' => 'Kejar (catch-up)', 'pilihan' => 'Imunisasi pilihan'];

    public const RUTE = ['IM' => 'Intramuskular', 'SC' => 'Subkutan', 'ID' => 'Intradermal', 'PO' => 'Oral (tetes)'];

    public const LOKASI = ['LA' => 'Lengan kiri', 'RA' => 'Lengan kanan', 'LT' => 'Paha kiri', 'RT' => 'Paha kanan', 'MO' => 'Mulut'];

    /**
     * Jadwal imunisasi rutin bayi/baduta (ringkas, mengacu jadwal program nasional).
     * [antigen, dosis_ke, label, usia minimal (bulan), program]. Periksa kembali bila jadwal resmi berubah.
     */
    public const JADWAL = [
        ['HB0', 1, 'HB-0', 0, 'rutin'], ['BCG', 1, 'BCG', 0, 'rutin'], ['POLIO', 1, 'Polio 1', 0, 'rutin'],
        ['DPT', 1, 'DPT-HB-Hib 1', 2, 'rutin'], ['POLIO', 2, 'Polio 2', 2, 'rutin'], ['PCV', 1, 'PCV 1', 2, 'rutin'], ['ROTA', 1, 'Rotavirus 1', 2, 'rutin'],
        ['DPT', 2, 'DPT-HB-Hib 2', 3, 'rutin'], ['POLIO', 3, 'Polio 3', 3, 'rutin'], ['PCV', 2, 'PCV 2', 3, 'rutin'], ['ROTA', 2, 'Rotavirus 2', 3, 'rutin'],
        ['DPT', 3, 'DPT-HB-Hib 3', 4, 'rutin'], ['POLIO', 4, 'Polio 4', 4, 'rutin'], ['IPV', 1, 'IPV 1', 4, 'rutin'], ['ROTA', 3, 'Rotavirus 3', 4, 'rutin'],
        ['MR', 1, 'MR 1', 9, 'rutin'], ['IPV', 2, 'IPV 2', 9, 'rutin'], ['PCV', 3, 'PCV 3', 12, 'rutin'],
        ['DPT', 4, 'DPT-HB-Hib 4', 18, 'lanjutan'], ['MR', 2, 'MR 2', 18, 'lanjutan'],
    ];

    public function kunjungan()
    {
        return $this->belongsTo(Kunjungan::class);
    }

    public function pasien()
    {
        return $this->belongsTo(Pasien::class);
    }

    public function vaksin()
    {
        return $this->belongsTo(Vaksin::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Status jadwal untuk seorang anak: sudah (tanggal), jatuh tempo, atau belum waktunya.
     *
     * @param  Collection<Imunisasi>  $riwayat  (dengan relasi vaksin & kunjungan)
     */
    public static function statusJadwal(Pasien $pasien, Collection $riwayat): array
    {
        $usiaBulan = $pasien->tanggal_lahir ? (int) $pasien->tanggal_lahir->diffInMonths(today()) : -1;
        $sudah = $riwayat->mapWithKeys(fn ($i) => [$i->vaksin->antigen.'#'.$i->dosis_ke => $i->kunjungan->tanggal]);

        return collect(self::JADWAL)->map(fn ($j) => [
            'label' => $j[2], 'usia' => $j[3], 'program' => $j[4],
            'tanggal' => $sudah[$j[0].'#'.$j[1]] ?? null,
            'status' => isset($sudah[$j[0].'#'.$j[1]]) ? 'sudah' : ($usiaBulan >= $j[3] ? 'jatuh_tempo' : 'belum'),
        ])->all();
    }
}
