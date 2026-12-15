<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalId;
use Illuminate\Database\Eloquent\Model;

/**
 * Odontogram per kunjungan (snapshot kondisi seluruh gigi), penomoran FDI.
 * Format data: [nomor_gigi => ['k' => kondisi_gigi|null, 's' => [permukaan => kondisi_permukaan]]]
 * Permukaan: M (mesial), D (distal), O (oklusal / insisal), V (vestibular), L (lingual / palatal).
 */
class Odontogram extends Model
{
    use HasGlobalId;

    protected $fillable = ['kunjungan_id', 'pasien_id', 'data', 'catatan', 'mulut', 'klinis', 'user_id'];
    protected $casts = ['data' => 'array', 'mulut' => 'array', 'klinis' => 'array'];

    public const PERMUKAAN = ['M', 'D', 'O', 'V', 'L'];

    /** Kondisi yang ditandai per permukaan: [label, warna] */
    public const KONDISI_PERMUKAAN = [
        'car' => ['Karies', '#ef4444'],
        'amf' => ['Tambalan amalgam', '#475569'],
        'cof' => ['Tambalan komposit', '#22c55e'],
        'gic' => ['Tambalan GIC', '#0ea5e9'],
        'fis' => ['Fissure sealant', '#a855f7'],
    ];

    /** Kondisi yang berlaku untuk seluruh gigi: [label, simbol] */
    public const KONDISI_GIGI = [
        'mis' => ['Gigi hilang', 'X'],
        'rrx' => ['Sisa akar', '√'],
        'nvt' => ['Non-vital', '▽'],
        'rct' => ['Perawatan saluran akar', '▼'],
        'cfr' => ['Fraktur', '#'],
        'une' => ['Belum erupsi', 'UE'],
        'pre' => ['Erupsi sebagian', 'PE'],
        'imp' => ['Impaksi', 'IMP'],
        'fmc' => ['Mahkota logam', ''],
        'poc' => ['Mahkota porselen', ''],
        'ipx' => ['Implan', 'IPX'],
        'prd' => ['Gigi tiruan lepasan', 'PRD'],
    ];

    /** Kondisi gigi yang digambar sebagai bingkai (mahkota): [kode => warna] */
    public const MAHKOTA = ['fmc' => '#334155', 'poc' => '#f59e0b'];

    public function kunjungan() { return $this->belongsTo(Kunjungan::class); }
    public function pasien() { return $this->belongsTo(Pasien::class); }

    public static function semuaGigi(): array
    {
        $gigi = [];
        foreach ([1 => 8, 2 => 8, 3 => 8, 4 => 8, 5 => 5, 6 => 5, 7 => 5, 8 => 5] as $kuadran => $jumlah) {
            for ($i = 1; $i <= $jumlah; $i++) $gigi[] = $kuadran * 10 + $i;
        }
        return $gigi;
    }

    /** Validasi & normalisasi input JSON dari form; entri tidak valid dibuang. */
    public static function bersihkan(mixed $input): array
    {
        $raw = is_string($input) ? json_decode($input, true) : $input;
        if (! is_array($raw)) return [];

        $valid = self::semuaGigi();
        $out = [];
        foreach ($raw as $gigi => $v) {
            if (! is_numeric($gigi) || ! in_array((int) $gigi, $valid, true) || ! is_array($v)) continue;

            $k = $v['k'] ?? null;
            $k = is_string($k) && array_key_exists($k, self::KONDISI_GIGI) ? $k : null;
            $s = collect(is_array($v['s'] ?? null) ? $v['s'] : [])
                ->filter(fn ($c, $p) => in_array($p, self::PERMUKAAN, true) && is_string($c) && array_key_exists($c, self::KONDISI_PERMUKAAN))
                ->all();

            if ($k || $s) $out[(int) $gigi] = array_filter(['k' => $k, 's' => $s ?: null]);
        }
        ksort($out);
        return $out;
    }

    /**
     * Pemeriksaan mulut dari form (Playbook Gigi bab 5). Pilihan di luar daftar dibuang; keterangan hanya untuk diastema dan gigi anomali yang "ada".
     *
     * @return array<string, mixed>
     */
    public static function bersihkanMulut(mixed $input): array
    {
        $raw = is_array($input) ? $input : [];
        $out = [];
        foreach (config('satusehat_odontogram.mulut') as $kunci => [, , $jenis, $opsi]) {
            $nilai = $raw[$kunci] ?? null;
            if ($jenis === 'multi') {
                $pilih = array_values(array_unique(array_filter((array) $nilai, fn ($o) => is_string($o) && isset($opsi[$o]))));
                if ($pilih) {
                    $out[$kunci] = $pilih;
                }

                continue;
            }
            if (! is_string($nilai) || ! isset($opsi[$nilai])) {
                continue;
            }
            $out[$kunci] = $nilai;
            $ket = trim((string) ($raw[$kunci.'_ket'] ?? ''));
            if ($jenis === 'ket' && $nilai === 'ada' && $ket !== '') {
                $out[$kunci.'_ket'] = mb_substr($ket, 0, 100);
            }
        }

        return $out;
    }

    /**
     * Status kehamilan, indeks OHIS, dan prognosis dari form (Playbook Gigi bab 3, 4, 11). Pilihan di luar daftar dibuang.
     * Bentuk: ['kehamilan' => kunci, 'prognosis' => kunci, 'ohis' => ['debris' => [fdi => 0-3], 'kalkulus' => [fdi => 0-3]]].
     *
     * @return array<string, mixed>
     */
    public static function bersihkanKlinis(mixed $input, bool $perempuan = true): array
    {
        $raw = is_array($input) ? $input : [];
        $out = [];
        foreach (['kehamilan', 'prognosis'] as $kunci) {
            $nilai = $kunci === 'kehamilan' && ! $perempuan ? null : ($raw[$kunci] ?? null);
            if (is_string($nilai) && isset(config("satusehat_gigi.$kunci.nilai")[$nilai])) {
                $out[$kunci] = $nilai;
            }
        }
        foreach (['debris', 'kalkulus'] as $jenis) {
            foreach (array_keys(config('satusehat_gigi.ohis.gigi')) as $gigi) {
                $skor = $raw['ohis'][$jenis][$gigi] ?? null;
                if (is_numeric($skor) && in_array((int) $skor, [0, 1, 2, 3], true) && (string) $skor !== '') {
                    $out['ohis'][$jenis][$gigi] = (int) $skor;
                }
            }
        }

        return $out;
    }

    /** Ringkasan status kehamilan, OHIS, dan prognosis untuk resume: [label => teks]. */
    public function ringkasKlinis(): array
    {
        $baris = [];
        if ($v = $this->klinis['kehamilan'] ?? null) {
            $baris['Status kehamilan'] = config("satusehat_gigi.kehamilan.nilai.$v")[0] ?? $v;
        }
        foreach (['debris' => 'Indeks debris', 'kalkulus' => 'Indeks kalkulus'] as $jenis => $label) {
            $skor = (array) ($this->klinis['ohis'][$jenis] ?? []);
            if ($skor) {
                $baris[$label] = collect($skor)->map(fn ($n, $g) => "$g: $n")->implode(', ');
            }
        }
        if ($v = $this->klinis['prognosis'] ?? null) {
            $baris['Prognosis'] = config("satusehat_gigi.prognosis.nilai.$v")[0] ?? $v;
        }

        return $baris;
    }

    /** Ringkasan pemeriksaan mulut untuk resume dan cetak: [label => teks]. */
    public function ringkasMulut(): array
    {
        $baris = [];
        foreach (config('satusehat_odontogram.mulut') as $kunci => [$label, , $jenis, $opsi]) {
            $nilai = $this->mulut[$kunci] ?? null;
            if ($jenis === 'multi' && $nilai) {
                $baris[$label] = collect($nilai)->map(fn ($o) => $opsi[$o][0] ?? $o)->implode(', ');
            } elseif ($jenis !== 'multi' && is_string($nilai) && isset($opsi[$nilai])) {
                $baris[$label] = $opsi[$nilai][0].(filled($this->mulut[$kunci.'_ket'] ?? null) ? ' ('.$this->mulut[$kunci.'_ket'].')' : '');
            }
        }

        return $baris;
    }

    public static function namaPermukaan(int $gigi, string $p): string
    {
        return $p === 'O' && in_array($gigi % 10, [1, 2, 3], true) ? 'I' : $p;
    }

    /** Daftar temuan per gigi dalam bentuk teks. */
    public static function temuan(array $data): array
    {
        ksort($data);
        $hasil = [];
        foreach ($data as $gigi => $t) {
            $bagian = [];
            if (! empty($t['k'])) $bagian[] = self::KONDISI_GIGI[$t['k']][0] ?? $t['k'];
            $per = [];
            foreach ($t['s'] ?? [] as $p => $c) $per[$c][] = self::namaPermukaan((int) $gigi, $p);
            foreach ($per as $c => $ps) $bagian[] = (self::KONDISI_PERMUKAAN[$c][0] ?? $c).' ('.implode(', ', $ps).')';
            if ($bagian) $hasil[] = ['gigi' => (int) $gigi, 'teks' => implode('; ', $bagian)];
        }
        return $hasil;
    }

    /** Indeks DMF-T (gigi tetap) dan def-t (gigi sulung). */
    public static function dmf(array $data): array
    {
        $r = ['D' => 0, 'M' => 0, 'F' => 0, 'd' => 0, 'e' => 0, 'f' => 0];
        foreach ($data as $gigi => $t) {
            $tetap = intdiv((int) $gigi, 10) <= 4;
            $s = array_values($t['s'] ?? []);
            $k = $t['k'] ?? null;
            if ($k === 'mis') $r[$tetap ? 'M' : 'e']++;
            elseif (in_array('car', $s, true) || $k === 'rrx') $r[$tetap ? 'D' : 'd']++;
            elseif (array_intersect($s, ['amf', 'cof', 'gic']) || isset(self::MAHKOTA[$k])) $r[$tetap ? 'F' : 'f']++;
        }
        $r['DMF'] = $r['D'] + $r['M'] + $r['F'];
        $r['def'] = $r['d'] + $r['e'] + $r['f'];
        return $r;
    }
}
