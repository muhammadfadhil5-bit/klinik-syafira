<?php

namespace App\Console\Commands;

use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Penjamin;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Memindahkan identitas pasien aplikasi lama (koneksi "arsip", hanya baca) ke tabel pasiens.
 * Tidak ada data yang ditebak; laporan hanya memuat jumlah dan nomor RM lama.
 */
class MigrasiPasienLama extends Command
{
    protected $signature = 'migrasi:pasien-lama {--outlet= : Kode outlet tujuan} {--dry-run : Jalankan semua aturan tanpa menyimpan}';

    protected $description = 'Pindahkan data pasien dari aplikasi lama';

    private const POTONGAN = 500;

    public function handle(): int
    {
        if (! $kode = $this->option('outlet')) {
            $this->error('Pilih outlet tujuan: --outlet=<kode>.');

            return self::FAILURE;
        }
        if (! $outlet = Outlet::where('kode', $kode)->first()) {
            $this->error("Outlet dengan kode {$kode} tidak ada.");

            return self::FAILURE;
        }

        try {
            $lama = DB::connection('arsip');
            $total = $lama->table('pasien')->count();
            $kk = $lama->table('kk')->get()->keyBy(fn ($r) => trim($r->no_medrec));
            $status = $lama->table('status_pasien')->get()->groupBy(fn ($r) => $this->kunci($r->no_medrec, $r->no_pasien));
            $namaKartu = $lama->table('kartu')->pluck('nama_kartu', 'id_kartu');
        } catch (Throwable) {
            $this->error('Database lama tidak bisa dibuka. Cek koneksi arsip di .env.');

            return self::FAILURE;
        }

        // Semua pemetaan diperiksa sebelum ada yang ditulis
        $peta = config('migrasi_pasien.kartu');
        $penjamin = Penjamin::pluck('jenis', 'id');
        $dipakai = $status->flatten(1)->pluck('id_kartu')->unique();
        foreach ($dipakai as $id) {
            if ($namaKartu->has($id) && ! $penjamin->has($peta[$id] ?? 0)) {
                $this->error("Kartu id {$id} belum dipetakan ke penjamin. Lengkapi config/migrasi_pasien.php.");

                return self::FAILURE;
            }
        }
        $umum = (int) config('migrasi_pasien.umum');
        if (! $penjamin->has($umum)) {
            $this->error('Penjamin Umum belum diisi di config/migrasi_pasien.php.');

            return self::FAILURE;
        }

        // Berapa baris per pasangan nomor lama yang sudah pernah masuk, supaya aman dijalankan ulang.
        // Nomor ganda di data lama tetap masuk semua.
        $sudah = DB::table('pasiens')->where('sumber_data', 'migrasi')->get(['no_rm_lama', 'no_keluarga_lama'])
            ->flatMap(fn ($p) => array_map(fn (string $rm) => $this->kunci($rm, $p->no_keluarga_lama), explode(',', (string) $p->no_rm_lama)))
            ->countBy()->all();

        $kering = (bool) $this->option('dry-run');
        $hasil = ['mode' => $kering ? 'dry-run' : 'simpan', 'outlet' => $kode, 'dibaca' => 0, 'masuk' => 0, 'dilewati' => 0,
            'ditolak' => [], 'tanggal_lahir_kosong' => 0, 'penjamin' => []];
        $ditolak = [];
        $baris = $lama->table('pasien')->orderBy('no_medrec')->orderBy('no_pasien')->orderBy('nama_pasien')->orderBy('tgl_lahir')->cursor();

        foreach ($baris->chunk(self::POTONGAN) as $potongan) {
            $siap = [];
            foreach ($potongan as $p) {
                $hasil['dibaca']++;
                $kunci = $this->kunci($p->no_medrec, $p->no_pasien);
                if (($sudah[$kunci] ?? 0) > 0) {
                    $sudah[$kunci]--;
                    $hasil['dilewati']++;

                    continue;
                }
                $alasan = match (true) {
                    ! in_array($p->jenkel, ['L', 'P'], true) => 'jenis kelamin kosong',
                    trim($p->nama_pasien) === '' => 'nama kosong',
                    default => null,
                };
                if ($alasan) {
                    $ditolak[] = [trim($p->no_medrec), $alasan];

                    continue;
                }
                $siap[] = $this->petakan($p, $kk->get(trim($p->no_pasien)), $status->get($kunci, collect()), $penjamin->all(), $umum);
            }

            try {
                if (! $kering && $siap) {
                    DB::transaction(function () use ($siap, $outlet) {
                        foreach ($siap as $data) {
                            $pasien = new Pasien(Arr::except($data, 'terdaftar') + ['outlet_id' => $outlet->id, 'no_rm' => $this->nomorRm($data['no_rm_lama'])]);
                            if ($data['terdaftar']) {
                                $pasien->created_at = $data['terdaftar'];
                            }
                            $pasien->save();
                        }
                    });
                }
                foreach ($siap as $data) {
                    $hasil['masuk']++;
                    $hasil['tanggal_lahir_kosong'] += $data['tanggal_lahir'] ? 0 : 1;
                    $hasil['penjamin'][$data['penjamin_id']] = ($hasil['penjamin'][$data['penjamin_id']] ?? 0) + 1;
                }
            } catch (Throwable $e) {
                // Pesan database bisa memuat data pasien, jadi hanya kodenya yang dicatat
                foreach ($siap as $data) {
                    $ditolak[] = [$data['no_rm_lama'], 'potongan gagal disimpan (kode '.$e->getCode().')'];
                }
            }
        }

        $hasil['ditolak'] = array_count_values(array_column($ditolak, 1));
        $folder = storage_path('app/migrasi');
        File::ensureDirectoryExists($folder);
        $waktu = now()->format('Ymd_His');
        File::put("{$folder}/ringkasan_{$waktu}.json", json_encode($hasil, JSON_PRETTY_PRINT));
        File::put("{$folder}/ditolak_{$waktu}.csv", "no_medrec,alasan\n".implode('', array_map(fn ($d) => "\"{$d[0]}\",\"{$d[1]}\"\n", $ditolak)));

        $this->table(['Di database lama', 'Dibaca', 'Masuk', 'Dilewati', 'Ditolak', 'Tanpa tanggal lahir'],
            [[$total, $hasil['dibaca'], $hasil['masuk'], $hasil['dilewati'], count($ditolak), $hasil['tanggal_lahir_kosong']]]);
        $this->info(($kering ? 'Dry-run: tidak ada yang disimpan. ' : '')."Laporan: {$folder}/ringkasan_{$waktu}.json");

        return self::SUCCESS;
    }

    /** Nomor RM mengikuti nomor lama. Yang sudah dipakai pasien lain diberi akhiran /2, /3, dst. */
    private function nomorRm(string $lama): string
    {
        $nomor = $lama;
        for ($i = 2; DB::table('pasiens')->where('no_rm', $nomor)->exists(); $i++) {
            $nomor = "{$lama}/{$i}";
        }

        return $nomor;
    }

    private function kunci(?string $medrec, ?string $keluarga): string
    {
        return mb_strtolower(trim((string) $medrec).'|'.trim((string) $keluarga));
    }

    private function petakan(object $p, ?object $kk, $kartu, array $penjamin, int $umum): array
    {
        $peta = config('migrasi_pasien.kartu');

        // Usulan PT-5: kartu aktif lebih dulu, lalu BPJS bernomor, lalu penjamin lain bernomor, lalu Umum
        $pilih = $kartu->map(function ($s) use ($peta, $penjamin, $umum) {
            $id = (int) ($peta[$s->id_kartu] ?? $umum);
            $nomor = $this->isi($s->no_kartu);
            $jenis = $penjamin[$id] ?? 'umum';

            return ['id' => $id, 'nomor' => $nomor, 'nilai' => ($s->ket === 'aktif' ? 10 : 0)
                + ($jenis === 'bpjs' && $nomor ? 3 : ($jenis !== 'umum' && $nomor ? 2 : ($jenis === 'umum' ? 1 : 0)))];
        })->sortByDesc('nilai')->first();

        $bagian = fn (string $k) => $this->isi($p->$k) ?: $this->isi($kk->$k ?? null);
        $alamat = collect([$bagian('alamat'), ($d = $bagian('desa')) ? "Ds. {$d}" : null,
            ($c = $bagian('kec')) ? "Kec. {$c}" : null, ($b = $bagian('kab')) ? "Kab. {$b}" : null])->filter()->implode(', ');
        $tempat = $this->isi($p->tmp_lahir);

        return [
            'no_rm_lama' => trim($p->no_medrec),
            'no_keluarga_lama' => $this->isi($p->no_pasien),
            'sumber_data' => 'migrasi',
            'nama' => trim($p->nama_pasien),
            'nama_kepala_keluarga' => $this->isi($p->nama_kk) ?: $this->isi($kk->nama_kk ?? null),
            'jenis_kelamin' => $p->jenkel,
            'tanggal_lahir' => $this->tanggal($p->tgl_lahir),
            'tempat_lahir' => $tempat && ! preg_match('/\d/', $tempat) ? $tempat : null,
            'golongan_darah' => in_array($p->goldar, ['A', 'B', 'O', 'AB'], true) ? $p->goldar : null,
            'telepon' => $this->isi($p->telp),
            'alamat' => $alamat ?: null,
            'penjamin_id' => $pilih['id'] ?? $umum,
            'no_kartu' => $pilih['nomor'] ?? null,
            'terdaftar' => $this->tanggal($p->tgl_daftar),
        ];
    }

    private function isi(?string $v): ?string
    {
        $v = trim((string) $v);

        return in_array($v, ['', '-', '0'], true) ? null : $v;
    }

    /** Hanya tanggal yang benar-benar ada; "00", tanggal masa depan, atau tak masuk akal dibiarkan kosong. */
    private function tanggal(?string $v): ?string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $t = "{$m[1]}-{$m[2]}-{$m[3]}";

        return (int) $m[1] >= 1900 && Carbon::parse($t)->lte(today()) ? $t : null;
    }
}
