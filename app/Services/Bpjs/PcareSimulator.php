<?php

namespace App\Services\Bpjs;

use App\Models\Dokter;
use App\Models\Icd10;
use App\Models\Pasien;
use Illuminate\Support\Facades\Cache;

/**
 * Server PCare tiruan untuk mode "simulasi". Respons dienkripsi & dikompres seperti server asli,
 * sehingga seluruh jalur dekripsi tetap teruji. Tidak ada data yang keluar dari server klinik.
 *
 * Aturan simulasi peserta:
 *   - nomor kartu/NIK berawalan 9  → tidak ditemukan
 *   - nomor kartu berakhiran 0000  → peserta TIDAK AKTIF
 *   - selainnya                    → peserta aktif (nama diambil dari data pasien lokal bila ada)
 */
class PcareSimulator
{
    public const KD_PROVIDER = '0114U163';

    public function __construct(private array $cfg) {}

    public function __invoke(string $method, string $url, array $headers, ?string $body): array
    {
        $path = trim(parse_url($url, PHP_URL_PATH) ?? '', '/');
        foreach ([$this->cfg['url_dev'], $this->cfg['antrean_url_dev']] as $u) {
            $base = trim(parse_url($u, PHP_URL_PATH) ?? '', '/');
            if ($base !== '' && str_starts_with($path, $base.'/')) { $path = trim(substr($path, strlen($base)), '/'); break; }
        }

        [$code, $message, $response] = $this->route($method, explode('/', $path), json_decode($body ?? 'null', true) ?: []);

        $key = $this->cfg['cons_id'].$this->cfg['secret_key'].$headers['X-timestamp'];
        return [200, json_encode([
            'response' => $response === null ? null : PcareClient::encodeResponse($response, $key),
            'metaData' => ['message' => $message, 'code' => $code],
        ])];
    }

    private function route(string $method, array $seg, array $body): array
    {
        return match (true) {
            $method === 'GET' && $seg[0] === 'peserta' => $this->peserta(($seg[1] ?? '') === 'nik' ? 'nik' : 'kartu', ($seg[1] ?? '') === 'nik' ? ($seg[2] ?? '') : ($seg[1] ?? '')),
            $method === 'GET' && $seg[0] === 'kunjungan' && ($seg[1] ?? '') === 'peserta' => $this->riwayat(),
            $method === 'GET' && $seg[0] === 'dokter' => $this->dokter(),
            $method === 'GET' && $seg[0] === 'poli' => $this->poli(),
            $method === 'GET' && $seg[0] === 'spesialis' => $this->spesialis(array_slice($seg, 1)),
            $method === 'GET' && $seg[0] === 'diagnosa' => $this->diagnosa(urldecode($seg[1] ?? '')),
            $method === 'POST' && $seg[0] === 'pendaftaran' => $this->daftar($body),
            $method === 'DELETE' && $seg[0] === 'pendaftaran' => [200, 'OK', null],
            in_array($method, ['POST', 'PUT']) && $seg[0] === 'kunjungan' => $this->kunjungan($method, $body),
            $method === 'DELETE' && $seg[0] === 'kunjungan' => [200, 'OK', null],
            $method === 'POST' && $seg[0] === 'antrean' => $this->antrean($seg[1] ?? '', $body),
            default => [404, 'Endpoint tidak dikenal (simulasi)', null],
        };
    }

    private function riwayat(): array
    {
        return [200, 'OK', ['count' => 1, 'list' => [[
            'noKunjungan' => 'SIMULASI-1', 'tglKunjungan' => now()->subMonth()->format('d-m-Y'),
            'providerPelayanan' => ['nmProvider' => 'KLINIK SIMULASI'], 'poli' => ['nmPoli' => 'POLI UMUM'], 'keluhan' => 'Batuk pilek',
            'diagnosa1' => ['kdDiag' => 'J06.9', 'nmDiag' => 'Acute upper respiratory infection'],
            'sistole' => 120, 'diastole' => 80, 'beratBadan' => 55, 'tinggiBadan' => 160, 'respRate' => 20, 'heartRate' => 80,
            'dokter' => ['nmDokter' => 'dr. Simulasi'], 'statusPulang' => ['nmStatusPulang' => 'Berobat Jalan'],
        ]]]];
    }

    private function peserta(string $jenis, string $no): array
    {
        if ($no === '' || str_starts_with($no, '9') || ! ctype_digit($no)) return [204, 'Data peserta tidak ditemukan', null];

        $p = Pasien::where($jenis === 'nik' ? 'nik' : 'no_kartu', $no)->first();
        $noKartu = $jenis === 'kartu' ? $no : ($p?->no_kartu ?: '000'.substr($no, -10));
        $aktif = ! str_ends_with($noKartu, '0000');

        return [200, 'OK', [
            'noKartu' => $noKartu,
            'nama' => mb_strtoupper($p?->nama ?? 'PESERTA SIMULASI'),
            'hubunganKeluarga' => 'PESERTA',
            'sex' => $p?->jenis_kelamin ?? 'L',
            'tglLahir' => ($p?->tanggal_lahir ?? now()->subYears(30))->format('d-m-Y'),
            'tglMulaiAktif' => '01-01-2020',
            'tglAkhirBerlaku' => '31-12-2030',
            'kdProviderPst' => ['kdProvider' => self::KD_PROVIDER, 'nmProvider' => 'KLINIK SIMULASI'],
            'kdProviderGigi' => ['kdProvider' => null, 'nmProvider' => null],
            'jnsKelas' => ['nama' => 'KELAS III', 'kode' => '3'],
            'jnsPeserta' => ['nama' => 'PBI (APBN)', 'kode' => '21'],
            'golDarah' => $p?->golongan_darah ?? '',
            'noHP' => $p?->telepon ?? '',
            'noKTP' => $p?->nik ?? ($jenis === 'nik' ? $no : ''),
            'aktif' => $aktif,
            'ketAktif' => $aktif ? 'AKTIF' : 'TIDAK AKTIF (MENUNGGAK IURAN)',
        ]];
    }

    private function dokter(): array
    {
        $list = Dokter::orderBy('id')->get()->map(fn ($d) => ['kdDokter' => (string) (100000 + $d->id), 'nmDokter' => mb_strtoupper($d->nama)]);
        return [200, 'OK', ['count' => $list->count(), 'list' => $list->values()]];
    }

    private function poli(): array
    {
        $list = collect([['001', 'UMUM'], ['002', 'GIGI & MULUT'], ['003', 'KIA'], ['008', 'KB'], ['020', 'LABORATORIUM']])
            ->map(fn ($p) => ['kdPoli' => $p[0], 'nmPoli' => $p[1], 'poliSakit' => $p[0] !== '020']);
        return [200, 'OK', ['count' => $list->count(), 'list' => $list->values()]];
    }

    private function diagnosa(string $q): array
    {
        $list = Icd10::where('kode', 'like', "$q%")->orWhere('nama', 'like', "%$q%")->limit(15)->get()
            ->map(fn ($d) => ['kdDiag' => $d->kode, 'nmDiag' => mb_strtoupper($d->nama), 'nonSpesialis' => true]);
        return [200, 'OK', ['count' => $list->count(), 'list' => $list->values()]];
    }

    private function daftar(array $b): array
    {
        if (str_ends_with($b['noKartu'] ?? '', '0000')) {
            return [412, 'PRECONDITION_FAILED', [['field' => 'noKartu', 'message' => 'Peserta tidak aktif']]];
        }
        if (empty($b['kdPoli'])) return [412, 'PRECONDITION_FAILED', [['field' => 'kdPoli', 'message' => 'Kode poli wajib diisi']]];

        $n = Cache::increment('pcare-sim-nourut-'.($b['tglDaftar'] ?? 'x').'-'.$b['kdPoli']);
        return [201, 'CREATED', ['field' => 'noUrut', 'message' => 'A'.$n]];
    }

    public const SPESIALIS = [
        'ANA' => ['ANAK', [['26', 'ANAK'], ['30', 'ANAK ALERGI IMUNOLOGI'], ['36', 'ANAK GASTRO-HEPATOLOGI']]],
        'INT' => ['PENYAKIT DALAM', [['3', 'PENYAKIT DALAM'], ['5', 'GINJAL-HIPERTENSI'], ['8', 'ENDOKRIN-METABOLIK-DIABETES']]],
        'JAN' => ['JANTUNG DAN PEMBULUH DARAH', [['56', 'JANTUNG DAN PEMBULUH DARAH']]],
        'OBG' => ['OBSTETRI & GINEKOLOGI', [['63', 'OBGYN'], ['64', 'FETOMATERNAL']]],
        'BED' => ['BEDAH', [['70', 'BEDAH'], ['72', 'BEDAH DIGESTIF']]],
        'MAT' => ['MATA', [['87', 'MATA']]],
        'THT' => ['THT-KL', [['92', 'THT-KL']]],
        'SAR' => ['SARAF', [['100', 'SARAF']]],
        'PAR' => ['PARU', [['104', 'PARU']]],
        'KLT' => ['KULIT DAN KELAMIN', [['110', 'KULIT DAN KELAMIN']]],
        'GIG' => ['GIGI', [['127', 'ORTHODONTI'], ['128', 'BEDAH MULUT'], ['131', 'KONSERVASI GIGI']]],
    ];

    private function spesialis(array $s): array
    {
        $list = fn ($items) => [200, 'OK', ['count' => count($items), 'list' => array_values($items)]];

        if ($s === []) return $list(collect(self::SPESIALIS)->map(fn ($v, $k) => ['kdSpesialis' => $k, 'nmSpesialis' => $v[0]])->values()->all());
        if ($s[0] === 'sarana') return $list([['kdSarana' => '1', 'nmSarana' => 'REKAM MEDIK'], ['kdSarana' => '2', 'nmSarana' => 'LABORATORIUM'], ['kdSarana' => '3', 'nmSarana' => 'RADIOLOGI'], ['kdSarana' => '4', 'nmSarana' => 'ECHO/USG']]);
        if ($s[0] === 'khusus') return $list([['kdKhusus' => 'IGD', 'nmKhusus' => 'IGD'], ['kdKhusus' => 'HDL', 'nmKhusus' => 'HEMODIALISA'], ['kdKhusus' => 'JIW', 'nmKhusus' => 'JIWA'], ['kdKhusus' => 'KLT', 'nmKhusus' => 'KUSTA'], ['kdKhusus' => 'PAR', 'nmKhusus' => 'TB-MDR'], ['kdKhusus' => 'THA', 'nmKhusus' => 'THALASEMIA'], ['kdKhusus' => 'HEM', 'nmKhusus' => 'HEMOFILI'], ['kdKhusus' => 'KEM', 'nmKhusus' => 'KEMOTERAPI']]);
        if (($s[1] ?? null) === 'subspesialis' && isset(self::SPESIALIS[$s[0]])) {
            return $list(array_map(fn ($x) => ['kdSubSpesialis' => $x[0], 'nmSubSpesialis' => $x[1], 'kdPoliRujuk' => $s[0]], self::SPESIALIS[$s[0]][1]));
        }
        if ($s[0] === 'rujuk') {
            // spesialis/rujuk/subspesialis/{kd}/sarana/{kd}/tglEstRujuk/{tgl} atau spesialis/rujuk/khusus/{kd}/...
            if (($s[2] ?? '') === '999') return [204, 'Faskes rujukan tidak tersedia', null];
            $rs = [['0114R001', 'RSUD KOTA CONTOH', 'Jl. Merdeka No. 1', '021-1111111', 9, 30], ['0114R002', 'RS UMUM SEJAHTERA', 'Jl. Sudirman No. 45', '021-2222222', 24, 40],
                ['0114R003', 'RS IBU DAN ANAK BUNDA', 'Jl. Kenanga No. 7', '021-3333333', 5, 25]];
            return $list(array_map(fn ($r) => ['kdppk' => $r[0], 'nmppk' => $r[1], 'alamatPpk' => $r[2], 'telpPpk' => $r[3], 'kelas' => 'B', 'nmkc' => 'KOTA CONTOH',
                'distance' => $r[4] * 1000, 'jadwal' => 'Senin-Jumat 08:00-14:00', 'jmlRujuk' => $r[4], 'kapasitas' => $r[5], 'persentase' => round($r[4] / $r[5] * 100, 2)], $rs));
        }
        return [404, 'Endpoint spesialis tidak dikenal (simulasi)', null];
    }

    /** WS Antrean FKTP: code 200 = sukses, 201 = gagal. */
    private function antrean(string $aksi, array $b): array
    {
        if (strlen((string) ($b['nomorkartu'] ?? '')) !== 13) return [201, 'Nomor kartu tidak valid', null];
        if (empty($b['kodepoli'])) return [201, 'Kode poli tidak valid', null];
        return match ($aksi) {
            'add' => empty($b['nomorantrean']) ? [201, 'Nomor antrean wajib diisi', null] : [200, 'Ok', null],
            'panggil' => in_array((int) ($b['status'] ?? 0), [1, 2], true) ? [200, 'Ok', null] : [201, 'Status tidak valid', null],
            'batal' => [200, 'Ok', null],
            default => [201, 'Endpoint antrean tidak dikenal (simulasi)', null],
        };
    }

    private function kunjungan(string $method, array $b): array
    {
        if (empty($b['kdDiag1'])) return [412, 'PRECONDITION_FAILED', [['field' => 'kdDiag1', 'message' => 'Diagnosa utama wajib diisi']]];
        $no = $b['noKunjungan'] ?? null ?: self::KD_PROVIDER.now()->format('ymd').'Y'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
        return [$method === 'POST' ? 201 : 200, $method === 'POST' ? 'CREATED' : 'OK', [['field' => 'noKunjungan', 'message' => $no]]];
    }
}
