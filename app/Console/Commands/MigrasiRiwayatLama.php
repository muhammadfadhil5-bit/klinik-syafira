<?php

namespace App\Console\Commands;

use App\Models\Outlet;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Memindahkan riwayat aplikasi lama (koneksi "arsip", hanya baca): rawat jalan dan inap, diagnosa,
 * tindakan, resep, tagihan, lab, pembelian dan penjualan obat, serta data pendukungnya. Tanpa --simpan hanya menghitung. Ditulis langsung ke tabel supaya tidak
 * memotong stok, tidak membuat jurnal, dan tidak masuk antrean kirim BPJS maupun SATUSEHAT.
 * Keluhan hanya berasal dari diagnosa kunjungan itu sendiri. Laporan hanya memuat jumlah.
 */
class MigrasiRiwayatLama extends Command
{
    protected $signature = 'migrasi:riwayat-lama {--outlet= : Kode outlet tujuan} {--simpan : Simpan; tanpa opsi ini hanya simulasi} {--rekam-medis : Hanya rekam medis, tanpa tagihan, deposit, obat masuk/keluar, supplier, dan pegawai}';

    protected $description = 'Pindahkan riwayat layanan dan transaksi dari aplikasi lama';

    private const DOKTER_TAK_DIKENAL = 'Dokter tidak diketahui';

    /** Nama di data lama yang sudah diganti di aplikasi mengikuti HFIS (bentuk tanpa gelar). */
    private const ALIAS_DOKTER = ['bhakti' => 'bhaktiwiranti', 'richardk' => 'richardkustanto'];

    /** kd_poli lama => kode poli aplikasi. */
    private const POLI = ['P001' => 'A', '005' => 'B', 'P002' => 'E', 'P003' => 'F', 'P004' => 'G', 'P005' => 'H', 'P007' => 'I'];

    private array $hitung = [];

    public function handle(): int
    {
        ini_set('memory_limit', '2G');

        $outlet = Outlet::where('kode', (string) $this->option('outlet'))->first();
        if (! $outlet) {
            $this->error('Pilih outlet tujuan yang ada: --outlet=<kode>.');

            return self::FAILURE;
        }
        try {
            DB::connection('arsip')->table('rawat_jalan')->limit(1)->get();
        } catch (Throwable) {
            $this->error('Database lama tidak bisa dibuka. Cek koneksi arsip di .env.');

            return self::FAILURE;
        }

        $poli = DB::table('polis')->where('outlet_id', $outlet->id)->pluck('id', 'kode');
        $umum = DB::table('penjamins')->where('jenis', 'umum')->orderByRaw("case when nama = 'Umum' then 0 else 1 end")->orderBy('id')->value('id');
        if (! isset($poli['A']) || ! $umum) {
            $this->error('Poli berkode A atau penjamin Umum belum ada.');

            return self::FAILURE;
        }

        $simpan = (bool) $this->option('simpan');
        if ($simpan && ! $this->confirm("Outlet tujuan: {$outlet->kode} — {$outlet->nama}. Simpan riwayat lama?")) {
            $this->info('Dibatalkan. Tidak ada yang disimpan.');

            return self::SUCCESS;
        }

        // Simulasi menjalankan penulisan yang sama di dalam transaksi lalu membatalkannya
        DB::beginTransaction();
        try {
            $this->pindahkan($outlet->id, $poli, (int) $umum);
            $simpan ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            // Pesan database bisa memuat data pasien, jadi hanya jenis dan kodenya yang dicatat
            $this->error('Gagal ('.class_basename($e).' '.$e->getCode().'). Tidak ada yang disimpan.');

            return self::FAILURE;
        }

        ksort($this->hitung);
        $this->table(['Bagian', 'Jumlah'], collect($this->hitung)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $folder = storage_path('app/migrasi');
        File::ensureDirectoryExists($folder);
        File::put($folder.'/riwayat_'.now()->format('Ymd_His').'.json', json_encode(['mode' => $simpan ? 'simpan' : 'simulasi'] + $this->hitung, JSON_PRETTY_PRINT));
        $this->info($simpan ? 'Tersimpan.' : 'Simulasi: tidak ada yang disimpan.');

        return self::SUCCESS;
    }

    private function pindahkan(int $outletId, Collection $poli, int $umum): void
    {
        $lama = DB::connection('arsip');
        $pasien = $this->petaPasien($outletId);
        $dokter = $this->petaDokter($outletId, $poli['A']);
        $penjamin = $this->petaPenjamin($umum);

        $dx = $this->perKunjungan('penggunaan_diagnosa', ['kd_diagnosa']);
        $namaDx = $lama->table('diagnosa')->pluck('nama_diagnosa', 'kd_diagnosa')->mapWithKeys(fn ($n, $k) => [strtoupper(trim($k)) => trim($n)]);
        $icd = DB::table('icd10s')->pluck('id', 'kode')->mapWithKeys(fn ($id, $k) => [strtoupper($k) => $id])->all();
        $tindakan = $this->masterTindakan();
        $obat = $this->masterObat($outletId);
        $tdk = $this->perKunjungan('penggunaan_tindakan', ['kd_tindakan', 'jml_tindakan', 'biaya_tindakan']);
        $elk = $this->perKunjungan('penggunaan_elektro', ['kd_elektro', 'jml_elektro', 'biaya_elektro']);
        $rsp = $this->perKunjungan('penggunaan_obat', ['kd_obat', 'jml_obat', 'harga_jual']);

        $antrian = DB::table('kunjungans')->where('outlet_id', $outletId)->selectRaw('tanggal, poli_id, max(no_antrian) n')
            ->groupBy('tanggal', 'poli_id')->get()->mapWithKeys(fn ($r) => [substr($r->tanggal, 0, 10).'|'.$r->poli_id => (int) $r->n])->all();
        $sudah = DB::table('kunjungans')->where('sumber', 'migrasi')->pluck('id', 'no_registrasi')->all();
        $sudahBayar = DB::table('pembayarans')->pluck('kunjungan_id')->flip()->all();
        $sudahLab = DB::table('order_penunjangs')->pluck('kunjungan_id')->flip()->all();
        $sudahInap = DB::table('rawat_inaps')->pluck('no_ranap')->flip()->all();
        $medis = (bool) $this->option('rekam-medis');
        $tagihan = $medis ? [] : $this->perKunjungan('tot_biaya', ['pengeluaran', 'pengeluaran_asli', 'bayar', 'sisa', 'deposit']);
        $konsul = $medis ? [] : $this->perKunjungan('penggunaan_dokter', ['besar_biaya']);
        $lab = $this->perKunjungan('penggunaan_lab', ['kd_lab', 'biaya_lab']);
        $deposit = $medis ? [] : $this->perKunjungan('deposit', ['sebesar', 'tgl_deposit'], 'no_daftar_inap');
        $kamar = $this->perKunjungan('penggunaan_ruangan', ['kd_ruangan']);
        $ruang = $lama->table('ruangan')->pluck('nama_ruangan', 'kd_ruangan');
        $kini = now();
        $terpakai = [];

        foreach (['rawat_jalan' => 'J', 'rawat_lab' => 'L', 'rawat_nebu' => 'N', 'rawat_inap' => 'I'] as $tabel => $huruf) {
            $nomor = 'no_daftar_'.($tabel === 'rawat_jalan' ? 'jalan' : substr($tabel, 6));
            foreach ($lama->table($tabel)->orderBy('tgl_masuk')->orderBy('no_medrec')->orderBy($nomor)->cursor() as $r) {
                $this->tambah('kunjungan dibaca');
                $tanggal = substr((string) $r->tgl_masuk, 0, 10);
                if (! preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $tanggal, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                    || $m[1] < 2000 || $tanggal > $kini->toDateString()) {
                    $this->tambah('kunjungan dilewati: tanggal tidak sah');

                    continue;
                }
                $rm = mb_strtolower(trim((string) $r->no_medrec));
                if (count($pasien[$rm] ?? []) !== 1) {
                    $this->tambah(isset($pasien[$rm]) ? 'kunjungan dilewati: nomor RM dipakai lebih dari satu pasien' : 'kunjungan dilewati: pasien tidak ada');

                    continue;
                }
                $kunci = $this->kunci($r->no_medrec, $r->tgl_masuk, $r->$nomor);
                $registrasi = 'L'.$huruf.'-'.substr(md5($kunci), 0, 20);
                if (isset($terpakai[$registrasi])) {
                    $this->tambah('kunjungan dilewati: baris ganda di data lama');

                    continue;
                }
                $terpakai[$registrasi] = true;
                $waktu = $tanggal.' 00:00:00';
                $cap = ['created_at' => $waktu, 'updated_at' => $waktu];
                $susulan = function (int $id) use (&$sudahBayar, &$sudahLab, $outletId, $registrasi, $kunci, $cap, $tagihan, $konsul, $tdk, $elk, $rsp, $lab, $tindakan) {
                    if (! isset($sudahBayar[$id]) && isset($tagihan[$kunci])) {
                        $this->simpanTagihan($id, $outletId, $registrasi, $tagihan[$kunci], $konsul[$kunci] ?? [], array_merge($tdk[$kunci] ?? [], $elk[$kunci] ?? []), $rsp[$kunci] ?? [], $cap);
                        $sudahBayar[$id] = true;
                    }
                    if (! isset($sudahLab[$id]) && isset($lab[$kunci])) {
                        $this->simpanLab($id, $outletId, $registrasi, $lab[$kunci], $tindakan['lab'], $cap);
                        $sudahLab[$id] = true;
                    }
                };
                $inap = function (int $id, int $pasienId, int $dokterId, int $penjaminId, ?string $diagnosa) use (&$sudahInap, $outletId, $registrasi, $r, $tabel, $waktu, $cap, $kunci, $tagihan, $deposit, $kamar, $ruang) {
                    if ($tabel === 'rawat_inap' && ! isset($sudahInap[$registrasi])) {
                        $this->simpanInap($outletId, $registrasi, [$id, $pasienId, $dokterId, $penjaminId], $diagnosa, $waktu,
                            substr((string) $r->tgl_keluar, 0, 10), $tagihan[$kunci] ?? [], $deposit[$kunci] ?? [],
                            collect($kamar[$kunci] ?? [])->map(fn ($k) => $ruang[$k[0]] ?? null)->filter()->unique()->implode(', '), $cap);
                        $sudahInap[$registrasi] = true;
                    }
                };
                if (isset($sudah[$registrasi])) {
                    $this->tambah('kunjungan sudah pernah masuk');
                    $k = DB::table('kunjungans')->find($sudah[$registrasi]);
                    $susulan($k->id);
                    $inap($k->id, $k->pasien_id, $k->dokter_id, $k->penjamin_id, $k->keluhan);

                    continue;
                }

                $poliId = $tabel === 'rawat_inap' ? $poli['A'] : ($poli[self::POLI[trim((string) ($r->poli ?? ''))] ?? ''] ?? null);
                if (! $poliId) {
                    $this->tambah('kunjungan dengan poli kosong/tak dikenal (masuk Poli Umum)');
                    $poliId = $poli['A'];
                }
                $dokterId = $dokter['peta'][trim((string) $r->no_dokter)] ?? null;
                if (! $dokterId) {
                    $this->tambah('kunjungan dengan dokter tidak diketahui');
                    $dokterId = $dokter['takDikenal'];
                }

                $diagnosa = collect($dx[$kunci] ?? [])->map(fn ($d) => strtoupper(trim($d[0])))->filter()->unique()->values();
                $keluhan = $diagnosa->map(fn ($k) => $namaDx[$k] ?? $k)->filter()->unique()->implode('; ');
                $this->tambah($keluhan === '' ? 'kunjungan tanpa diagnosa (keluhan kosong)' : 'kunjungan dengan keluhan dari diagnosa');
                $nomorAntre = $antrian[$tanggal.'|'.$poliId] = ($antrian[$tanggal.'|'.$poliId] ?? 0) + 1;

                $penjaminId = $penjamin[(int) ($r->id_kartu ?? 0)] ?? $umum;

                $id = DB::table('kunjungans')->insertGetId($cap + [
                    'uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'no_registrasi' => $registrasi,
                    'pasien_id' => $pasien[$rm][0], 'poli_id' => $poliId, 'dokter_id' => $dokterId,
                    'penjamin_id' => $penjaminId, 'tanggal' => $tanggal, 'no_antrian' => $nomorAntre,
                    'sumber' => 'migrasi', 'status' => 'selesai', 'keluhan' => $keluhan === '' ? null : '[Data lama] Diagnosa: '.$keluhan,
                ]);
                $this->tambah('kunjungan masuk');

                $this->simpanDiagnosa($id, $diagnosa, $namaDx, $icd, $cap);
                $this->simpanTindakan($id, $tdk[$kunci] ?? [], $tindakan['tindakan'], $cap);
                $this->simpanTindakan($id, $elk[$kunci] ?? [], $tindakan['elektro'], $cap);
                $this->simpanResep($id, $outletId, $registrasi, $rsp[$kunci] ?? [], $obat, $cap);
                $susulan($id);
                $inap($id, $pasien[$rm][0], $dokterId, $penjaminId, $keluhan === '' ? null : '[Data lama] Diagnosa: '.$keluhan);
            }
        }

        if (! $medis) {
            $this->pendukung($outletId);
            $this->penjualan($outletId, $obat);
            $this->pembelian($outletId, $obat);
        }
    }

    /**
     * pengeluaran = yang ditagih ke pasien, pengeluaran_asli = nilai layanan; selisihnya ditanggung penjamin.
     * Tidak membuat jurnal akuntansi.
     */
    private function simpanTagihan(int $kunjunganId, int $outletId, string $registrasi, array $tagihan, array $konsul, array $tindakan, array $obat, array $cap): void
    {
        $ditagih = array_sum(array_map(fn ($t) => (float) $t[0], $tagihan));
        $total = max($ditagih, array_sum(array_map(fn ($t) => (float) $t[1], $tagihan)));
        $bayar = array_sum(array_map(fn ($t) => (float) $t[2], $tagihan));
        $jasa = array_sum(array_map(fn ($k) => (float) $k[0], $konsul));
        $tdk = array_sum(array_map(fn ($t) => (float) $t[2] * max(1, (int) $t[1]), $tindakan));
        $rsp = array_sum(array_map(fn ($o) => (float) $o[2] * max(0, (int) $o[1]), $obat));
        $rincian = $jasa + $tdk + $rsp;

        DB::table('pembayarans')->insert($cap + [
            'uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'no_invoice' => $registrasi, 'kunjungan_id' => $kunjunganId,
            'biaya_konsul' => $jasa, 'biaya_tindakan' => $tdk, 'biaya_obat' => $rsp, 'biaya_admin' => max(0, $total - $rincian),
            'diskon' => max(0, $rincian - $total), 'total' => $total, 'ditanggung_penjamin' => $total - $ditagih,
            'bayar' => $bayar, 'kembali' => max(0, $bayar - $ditagih),
        ]);
        $this->tambah('tagihan masuk');
        if (array_sum(array_map(fn ($t) => (float) $t[3], $tagihan)) > 0) {
            $this->tambah('tagihan yang di data lama masih ada sisa');
        }
    }

    private function simpanLab(int $kunjunganId, int $outletId, string $registrasi, array $lama, array $master, array $cap): void
    {
        $baris = [];
        foreach ($lama as [$kode, $biaya]) {
            if ($id = $master[trim((string) $kode)] ?? null) {
                $baris[] = $cap + ['uuid' => (string) Str::ulid(), 'tindakan_id' => $id, 'tarif' => max(0, (float) $biaya)];
            } else {
                $this->tambah('lab dilewati: kode tidak ada di master lama');
            }
        }
        if (! $baris) {
            return;
        }
        $orderId = DB::table('order_penunjangs')->insertGetId($cap + [
            'uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'kunjungan_id' => $kunjunganId, 'jenis' => 'lab',
            'no_order' => $registrasi, 'status' => 'selesai', 'catatan_klinis' => '[Data lama] hasil pemeriksaan tidak tercatat',
        ]);
        DB::table('order_penunjang_items')->insert(array_map(fn ($b) => $b + ['order_penunjang_id' => $orderId], $baris));
        $this->tambah('pemeriksaan lab masuk', count($baris));
    }

    private function simpanInap(int $outletId, string $registrasi, array $ids, ?string $diagnosa, string $masuk, string $keluar, array $tagihan, array $deposit, string $kamar, array $cap): void
    {
        [$kunjunganId, $pasienId, $dokterId, $penjaminId] = $ids;
        $total = array_sum(array_map(fn ($t) => (float) $t[1], $tagihan));
        $ditagih = array_sum(array_map(fn ($t) => (float) $t[0], $tagihan));
        $sah = $keluar >= substr($masuk, 0, 10) && $keluar !== '0000-00-00';
        if (! $sah) {
            $this->tambah('rawat inap tanpa tanggal keluar');
        }
        $id = DB::table('rawat_inaps')->insertGetId($cap + [
            'uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'no_ranap' => $registrasi, 'pasien_id' => $pasienId,
            'kunjungan_id' => $kunjunganId, 'penjamin_id' => $penjaminId, 'dokter_id' => $dokterId,
            'diagnosa_masuk' => $diagnosa ? mb_substr($diagnosa, 0, 255) : null, 'catatan_admisi' => $kamar ? '[Data lama] Ruang: '.$kamar : null,
            'masuk_at' => $masuk, 'keluar_at' => $sah ? $keluar.' 00:00:00' : null, 'status' => 'lunas', 'total' => max($total, $ditagih),
            'ditanggung_penjamin' => max(0, $total - $ditagih), 'dibayar' => array_sum(array_map(fn ($t) => (float) $t[2], $tagihan)),
        ]);
        foreach ($deposit as [$jumlah, $tanggal]) {
            if ((float) $jumlah > 0) {
                DB::table('ranap_deposits')->insert($cap + ['uuid' => (string) Str::ulid(), 'rawat_inap_id' => $id,
                    'tanggal' => preg_match('/^[12]\d{3}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])/', $tanggal) ? substr($tanggal, 0, 10).' 00:00:00' : $masuk,
                    'jumlah' => (float) $jumlah, 'metode' => 'tunai']);
                $this->tambah('deposit masuk');
            }
        }
        $this->tambah('rawat inap masuk');
    }

    /** Supplier, ruang rawat, dan pegawai lama masuk sebagai data nonaktif. */
    private function pendukung(int $outletId): void
    {
        $lama = DB::connection('arsip');
        foreach ($lama->table('ruangan')->get() as $r) {
            $kode = mb_substr('LM-'.trim($r->kd_ruangan), 0, 10);
            if (! DB::table('ruangs')->where('outlet_id', $outletId)->where('kode', $kode)->exists()) {
                DB::table('ruangs')->insert(['uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'kode' => $kode, 'nama' => trim($r->nama_ruangan),
                    'kelas' => trim((string) $r->kelas) ?: '-', 'tarif_harian' => max(0, (float) $r->biaya_ruangan), 'is_active' => false]);
                $this->tambah('ruang rawat masuk');
            }
        }
        $bagian = $lama->table('bagian')->pluck('nama_bagian', 'kd_bagian');
        foreach ($lama->table('pegawai')->get() as $p) {
            $nip = mb_substr('LM-'.trim($p->nip), 0, 30);
            if (! DB::table('pegawais')->where('nip', $nip)->exists()) {
                DB::table('pegawais')->insert(['uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'nip' => $nip, 'nama' => trim($p->nama_pegawai),
                    'jabatan' => trim((string) ($bagian[$p->kd_bagian] ?? '')) ?: '-', 'telepon' => trim((string) $p->telp) ?: null, 'is_active' => false]);
                $this->tambah('pegawai masuk');
            }
        }
    }

    private function supplier(string $kode, ?object $s): int
    {
        $kode = mb_substr('LM-'.($kode ?: 'TANPA'), 0, 20);

        return DB::table('suppliers')->where('kode', $kode)->value('id') ?? DB::table('suppliers')->insertGetId([
            'uuid' => (string) Str::ulid(), 'kode' => $kode, 'nama' => trim((string) ($s->nama_supplier ?? '')) ?: 'Supplier tidak diketahui',
            'telepon' => mb_substr(trim((string) ($s->telp ?? '')), 0, 30) ?: null, 'alamat' => mb_substr(trim((string) ($s->alamat ?? '')), 0, 255) ?: null,
            'is_active' => false,
        ]);
    }

    /** Penjualan obat tanpa resep, dikelompokkan per faktur dan tanggal. Stok tidak dipotong. */
    private function penjualan(int $outletId, array $obat): void
    {
        $master = DB::table('obats')->where('outlet_id', $outletId)->get(['id', 'kode', 'nama', 'satuan'])->keyBy('id');
        $nota = DB::connection('arsip')->table('penjualan_obat')->get()->groupBy(fn ($r) => trim($r->no_faktur).'|'.substr((string) $r->tgl_faktur, 0, 10));
        foreach ($nota as $kunci => $baris) {
            $no = 'LJ-'.substr(md5($kunci), 0, 20);
            $tanggal = substr($kunci, -10);
            if (DB::table('penjualan_bebas')->where('no_nota', $no)->exists()) {
                continue;
            }
            $isi = $baris->filter(fn ($r) => isset($obat[trim($r->kd_obat)]) && (int) $r->jml_obat > 0);
            $this->tambah('baris penjualan dilewati', $baris->count() - $isi->count());
            if ($isi->isEmpty() || ! strtotime($tanggal) || $tanggal < '2000-01-01') {
                continue;
            }
            $total = $isi->sum(fn ($r) => (float) $r->jml_harga);
            $waktu = $tanggal.' 00:00:00';
            $id = DB::table('penjualan_bebas')->insertGetId(['uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'no_nota' => $no, 'tanggal' => $waktu,
                'subtotal' => $total, 'total' => $total, 'dibayar' => $total, 'metode' => 'tunai', 'status' => 'lunas', 'created_at' => $waktu, 'updated_at' => $waktu]);
            DB::table('penjualan_bebas_items')->insert($isi->map(function ($r) use ($id, $obat, $master) {
                $o = $master[$obat[trim($r->kd_obat)]];

                return ['uuid' => (string) Str::ulid(), 'penjualan_bebas_id' => $id, 'obat_id' => $o->id, 'kode_obat' => $o->kode,
                    'nama_obat' => mb_substr($o->nama, 0, 150), 'satuan' => $o->satuan ?: 'pcs', 'qty' => (int) $r->jml_obat,
                    'harga' => (float) $r->harga_jual, 'subtotal' => (float) $r->jml_harga];
            })->values()->all());
            $this->tambah('nota penjualan masuk');
            $this->tambah('baris penjualan masuk', $isi->count());
        }
    }

    /** Penerimaan obat menjadi pembelian yang sudah diterima dan lunas, supaya tidak muncul sebagai hutang. */
    private function pembelian(int $outletId, array $obat): void
    {
        $supplier = DB::connection('arsip')->table('supplier')->get()->keyBy(fn ($s) => trim($s->kd_supplier));
        $idSupplier = $supplier->map(fn ($s, $kode) => $this->supplier($kode, $s))->all();
        $po = DB::connection('arsip')->table('penerimaan_obat')->get()
            ->groupBy(fn ($r) => trim($r->no_po).'|'.trim($r->kd_supplier).'|'.substr((string) $r->tgl_terima, 0, 10));
        foreach ($po as $kunci => $baris) {
            $no = 'LB-'.substr(md5($kunci), 0, 20);
            $tanggal = substr($kunci, -10);
            if (DB::table('pembelians')->where('no_po', $no)->exists()) {
                continue;
            }
            $isi = $baris->filter(fn ($r) => isset($obat[trim($r->kd_obat)]) && (int) $r->jml_obat > 0);
            $this->tambah('baris pembelian dilewati', $baris->count() - $isi->count());
            if ($isi->isEmpty() || ! strtotime($tanggal) || $tanggal < '2000-01-01') {
                continue;
            }
            $kode = trim($baris->first()->kd_supplier);
            $total = $isi->sum(fn ($r) => (float) $r->harga_beli * (int) $r->jml_obat);
            $waktu = $tanggal.' 00:00:00';
            $id = DB::table('pembelians')->insertGetId(['uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'no_po' => $no,
                'supplier_id' => $idSupplier[$kode] ??= $this->supplier($kode, null), 'tanggal' => $tanggal, 'tanggal_terima' => $tanggal,
                'status' => 'diterima', 'subtotal' => $total, 'total' => $total, 'dibayar' => $total, 'catatan' => '[Data lama]',
                'created_at' => $waktu, 'updated_at' => $waktu]);
            DB::table('pembelian_items')->insert($isi->map(fn ($r) => ['uuid' => (string) Str::ulid(), 'pembelian_id' => $id,
                'obat_id' => $obat[trim($r->kd_obat)], 'qty' => (int) $r->jml_obat, 'harga' => (float) $r->harga_beli,
                'subtotal' => (float) $r->harga_beli * (int) $r->jml_obat])->values()->all());
            $this->tambah('penerimaan obat masuk');
            $this->tambah('baris pembelian masuk', $isi->count());
        }
    }

    private function simpanDiagnosa(int $kunjunganId, Collection $kode, Collection $nama, array &$icd, array $cap): void
    {
        $baris = [];
        foreach ($kode as $k) {
            if (! isset($icd[$k])) {
                if (! preg_match('/^[A-Z]\d\d(\.\d{1,2})?$/', $k) || ! isset($nama[$k])) {
                    $this->tambah('diagnosa bukan kode ICD (hanya tertulis di keluhan)');

                    continue;
                }
                $icd[$k] = DB::table('icd10s')->insertGetId(['uuid' => (string) Str::ulid(), 'kode' => $k, 'nama' => $nama[$k]]);
                $this->tambah('kode ICD baru');
            }
            $baris[] = $cap + ['uuid' => (string) Str::ulid(), 'kunjungan_id' => $kunjunganId, 'icd10_id' => $icd[$k], 'jenis' => $baris ? 'sekunder' : 'primer'];
        }
        if ($baris) {
            DB::table('kunjungan_diagnosas')->insert($baris);
            $this->tambah('diagnosa masuk', count($baris));
        }
    }

    private function simpanTindakan(int $kunjunganId, array $lama, array $master, array $cap): void
    {
        $baris = [];
        foreach ($lama as [$kode, $jumlah, $biaya]) {
            if (! $id = $master[trim((string) $kode)] ?? null) {
                $this->tambah('tindakan dilewati: kode tidak ada di master lama');

                continue;
            }
            $qty = max(1, (int) $jumlah);
            $tarif = max(0, (float) $biaya);
            $baris[] = $cap + ['uuid' => (string) Str::ulid(), 'kunjungan_id' => $kunjunganId, 'tindakan_id' => $id, 'qty' => $qty, 'tarif' => $tarif, 'subtotal' => $tarif * $qty];
        }
        if ($baris) {
            DB::table('kunjungan_tindakans')->insert($baris);
            $this->tambah('tindakan masuk', count($baris));
        }
    }

    private function simpanResep(int $kunjunganId, int $outletId, string $registrasi, array $lama, array $obat, array $cap): void
    {
        $baris = [];
        foreach ($lama as [$kode, $jumlah, $harga]) {
            $id = $obat[trim((string) $kode)] ?? null;
            if (! $id || (int) $jumlah < 1) {
                $this->tambah('obat dilewati: kode tidak dikenal atau jumlah nol');

                continue;
            }
            $baris[] = $cap + ['uuid' => (string) Str::ulid(), 'obat_id' => $id, 'qty' => (int) $jumlah,
                'harga' => max(0, (float) $harga), 'subtotal' => max(0, (float) $harga) * (int) $jumlah];
        }
        if (! $baris) {
            return;
        }
        $resepId = DB::table('reseps')->insertGetId($cap + [
            'uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'no_resep' => $registrasi,
            'kunjungan_id' => $kunjunganId, 'status' => 'diserahkan', 'diserahkan_at' => $cap['created_at'],
        ]);
        DB::table('resep_items')->insert(array_map(fn ($b) => $b + ['resep_id' => $resepId], $baris));
        $this->tambah('resep masuk');
        $this->tambah('baris obat masuk', count($baris));
    }

    /** Nomor RM lama (huruf kecil) => daftar id pasien. Lebih dari satu berarti tidak bisa dipastikan. */
    private function petaPasien(int $outletId): array
    {
        $peta = [];
        foreach (DB::table('pasiens')->where('outlet_id', $outletId)->whereNotNull('no_rm_lama')->get(['id', 'no_rm_lama']) as $p) {
            foreach (explode(',', $p->no_rm_lama) as $rm) {
                $peta[mb_strtolower(trim($rm))][] = $p->id;
            }
        }

        return $peta;
    }

    private function petaDokter(int $outletId, int $poliUmum): array
    {
        $ada = DB::table('dokters')->where('outlet_id', $outletId)->pluck('id', 'nama')->mapWithKeys(fn ($id, $n) => [$this->inti($n) => $id]);
        $peta = [];
        foreach (DB::connection('arsip')->table('dokter')->get(['no_dokter', 'nama_dokter']) as $d) {
            $inti = $this->inti($d->nama_dokter);
            if ($id = $ada[self::ALIAS_DOKTER[$inti] ?? $inti] ?? null) {
                $peta[trim($d->no_dokter)] = $id;
            }
        }
        $takDikenal = DB::table('dokters')->where('outlet_id', $outletId)->where('nama', self::DOKTER_TAK_DIKENAL)->value('id')
            ?? DB::table('dokters')->insertGetId(['uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'poli_id' => $poliUmum,
                'nama' => self::DOKTER_TAK_DIKENAL, 'is_active' => false]);

        return ['peta' => $peta, 'takDikenal' => $takDikenal];
    }

    /** Nama dokter tanpa gelar, spasi, dan tanda baca. */
    private function inti(string $nama): string
    {
        $nama = preg_replace('/,.*$/', '', mb_strtolower(trim($nama)));

        return preg_replace('/[^a-z]/', '', preg_replace('/^\s*(drg|dr)\b\.?/', '', $nama));
    }

    private function petaPenjamin(int $umum): array
    {
        $bpjs = DB::table('penjamins')->where('jenis', 'bpjs')->orderBy('id')->value('id') ?? $umum;
        $inhealth = DB::table('penjamins')->where('nama', 'like', '%Inhealth%')->value('id') ?? $umum;

        return [12 => $bpjs, 16 => $bpjs, 14 => $inhealth, 13 => $umum, 15 => $umum];
    }

    /** Tindakan dan elektro lama dimasukkan sebagai tindakan nonaktif supaya tidak muncul di pilihan. */
    private function masterTindakan(): array
    {
        $hasil = [];
        foreach (['tindakan' => ['T', 'kd_tindakan', 'nama_tindakan'], 'elektro' => ['E', 'kd_elektro', 'nama_elektro'], 'lab' => ['L', 'kd_lab', 'nama_lab']] as $tabel => [$huruf, $kolomKode, $kolomNama]) {
            $hasil[$tabel] = [];
            foreach (DB::connection('arsip')->table($tabel)->get() as $t) {
                $kode = 'LM-'.$huruf.trim($t->$kolomKode);
                $hasil[$tabel][trim($t->$kolomKode)] = DB::table('tindakans')->where('kode', $kode)->value('id')
                    ?? DB::table('tindakans')->insertGetId(['uuid' => (string) Str::ulid(), 'kode' => $kode, 'nama' => trim($t->$kolomNama) ?: $kode, 'jenis_penunjang' => $tabel === 'lab' ? 'lab' : null, 'is_active' => false]);
            }
        }

        return $hasil;
    }

    /** Obat lama dimasukkan nonaktif dengan stok nol: hanya untuk membaca riwayat. */
    private function masterObat(int $outletId): array
    {
        $hasil = [];
        $ada = DB::table('obats')->where('outlet_id', $outletId)->pluck('id', 'kode');
        foreach (DB::connection('arsip')->table('obat')->get() as $o) {
            $kode = 'LM-'.trim($o->kd_obat);
            $hasil[trim($o->kd_obat)] = $ada[$kode] ?? DB::table('obats')->insertGetId([
                'uuid' => (string) Str::ulid(), 'outlet_id' => $outletId, 'kode' => $kode, 'nama' => trim($o->nama_obat) ?: $kode,
                'satuan' => trim((string) ($o->satuan ?? '')) ?: 'pcs', 'harga_jual' => max(0, (float) ($o->harga_jual ?? 0)), 'stok' => 0, 'is_active' => false,
            ]);
        }

        return $hasil;
    }

    /** Baris pemakaian dikelompokkan per kunjungan (nomor RM, tanggal masuk, nomor daftar). */
    private function perKunjungan(string $tabel, array $kolom, string $kolomDaftar = 'no_daftar'): array
    {
        $hasil = [];
        foreach (DB::connection('arsip')->table($tabel)->select(array_merge(['no_medrec', 'tgl_masuk', $kolomDaftar.' as no_daftar'], $kolom))->cursor() as $r) {
            $hasil[$this->kunci($r->no_medrec, $r->tgl_masuk, $r->no_daftar)][] = array_map(fn ($k) => (string) $r->$k, $kolom);
            $this->tambah("sumber {$tabel}");
        }

        return $hasil;
    }

    private function kunci(mixed $rm, mixed $tanggal, mixed $nomor): string
    {
        return mb_strtolower(trim((string) $rm)).'|'.substr((string) $tanggal, 0, 10).'|'.trim((string) $nomor);
    }

    private function tambah(string $kunci, int $n = 1): void
    {
        $this->hitung[$kunci] = ($this->hitung[$kunci] ?? 0) + $n;
    }
}
