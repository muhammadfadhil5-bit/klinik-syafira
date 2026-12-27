<?php

namespace App\Services\Bpjs;

use App\Models\Pasien;
use App\Models\Kunjungan;
use Illuminate\Support\Carbon;

/**
 * Operasi bridging PCare tingkat aplikasi: cek peserta, pendaftaran, kunjungan, referensi.
 *
 * Catatan: struktur field mengikuti katalog PCare publik. Sebelum produksi, cocokkan kembali
 * dengan katalog/trust-mark BPJS terbaru untuk faskes Anda (mis. kode kesadaran, prognosa, TACC).
 */
class BpjsService
{
    public function __construct(private PcareClient $client) {}

    public function client(): PcareClient
    {
        return $this->client;
    }

    public function autoSync(): bool
    {
        return (bool) config('bpjs.auto_sync', true) && \App\Models\Outlet::aktif()->modul('bpjs');
    }

    /** @return array{ditemukan:bool, aktif?:bool, ...} */
    public function cekPeserta(string $nomor, string $jenis = 'kartu'): array
    {
        $nomor = preg_replace('/\D/', '', $nomor);
        if ($nomor === '' || ($jenis === 'nik' && strlen($nomor) !== 16) || ($jenis === 'kartu' && strlen($nomor) !== 13)) {
            throw new PcareException($jenis === 'nik' ? 'NIK harus 16 digit.' : 'Nomor kartu BPJS harus 13 digit.');
        }

        $res = $this->client->get($jenis === 'nik' ? "peserta/nik/$nomor" : "peserta/$nomor");
        if (in_array($res->code, [204, 404], true) || ($res->ok() && empty($res->data))) {
            return ['ditemukan' => false, 'pesan' => $res->message ?: 'Peserta tidak ditemukan.'];
        }
        if (! $res->ok()) throw new PcareException($res->error());

        $d = $res->data;
        $tgl = fn ($v) => $v ? rescue(fn () => Carbon::createFromFormat('d-m-Y', $v)->format('Y-m-d'), null, false) : null;

        return [
            'ditemukan' => true,
            'aktif' => (bool) ($d['aktif'] ?? false),
            'ketAktif' => $d['ketAktif'] ?? null,
            'noKartu' => $d['noKartu'] ?? null,
            'nama' => $d['nama'] ?? null,
            'nik' => ($d['noKTP'] ?? null) ?: ($jenis === 'nik' ? $nomor : null),
            'sex' => $d['sex'] ?? null,
            'tglLahir' => $tgl($d['tglLahir'] ?? null),
            'noHP' => $d['noHP'] ?? null,
            'golDarah' => $d['golDarah'] ?? null,
            'jenisPeserta' => $d['jnsPeserta']['nama'] ?? null,
            'kelas' => $d['jnsKelas']['nama'] ?? null,
            'kdProvider' => $d['kdProviderPst']['kdProvider'] ?? null,
            'provider' => $d['kdProviderPst']['nmProvider'] ?? null,
            'tglAkhirBerlaku' => $d['tglAkhirBerlaku'] ?? null,
        ];
    }

    /** Daftarkan kunjungan ke PCare (menghasilkan nomor urut). */
    public function daftarkan(Kunjungan $k): void
    {
        $this->jalankan($k, 'gagal_daftar', function () use ($k) {
            $k->loadMissing(['pasien', 'poli']);
            $noKartu = (string) $k->pasien->kartuBpjs();
            if (strlen($noKartu) !== 13) throw new PcareException('Nomor kartu BPJS pasien belum diisi / tidak 13 digit.');
            if (! $k->poli->kd_poli_bpjs) throw new PcareException("Kode poli BPJS untuk {$k->poli->nama} belum diatur di Data Master → Poli.");

            $peserta = $this->cekPeserta($noKartu);
            if (! $peserta['ditemukan']) throw new PcareException('Peserta BPJS tidak ditemukan.');
            if (! $peserta['aktif']) throw new PcareException('Peserta BPJS tidak aktif: '.($peserta['ketAktif'] ?? '-'));

            $res = $this->client->post('pendaftaran', [
                'kdProviderPeserta' => $peserta['kdProvider'],
                'tglDaftar' => $k->tanggal->format('d-m-Y'),
                'noKartu' => $noKartu,
                'kdPoli' => $k->poli->kd_poli_bpjs,
                'keluhan' => $k->keluhan,
                'kunjSakit' => true,
                'sistole' => 0, 'diastole' => 0, 'beratBadan' => 0, 'tinggiBadan' => 0,
                'respRate' => 0, 'lingkarPerut' => 0, 'heartRate' => 0,
                'rujukBalik' => 0,
                'kdTkp' => '10', // Rawat Jalan Tingkat Pertama
            ], $k->id);

            if (! $res->ok()) throw new PcareException($res->error());

            $k->update([
                'bpjs_status' => 'terdaftar',
                'bpjs_no_urut' => $res->field('noUrut'),
                'bpjs_error' => null,
                'bpjs_synced_at' => now(),
            ]);
        });
    }

    /** Hapus pendaftaran di PCare (mis. kunjungan dibatalkan sebelum diperiksa). */
    public function hapusPendaftaran(Kunjungan $k): void
    {
        if (! $k->bpjs_no_urut) {
            $k->update(['bpjs_status' => 'dibatalkan']);
            return;
        }
        $this->jalankan($k, $k->bpjs_status, function () use ($k) {
            $k->loadMissing(['pasien', 'poli']);
            $res = $this->client->delete(sprintf('pendaftaran/peserta/%s/tglDaftar/%s/noUrut/%s/kdPoli/%s',
                (string) $k->pasien->kartuBpjs(), $k->tanggal->format('d-m-Y'), $k->bpjs_no_urut, $k->poli->kd_poli_bpjs), $k->id);
            if (! $res->ok()) throw new PcareException($res->error());
            $k->update(['bpjs_status' => 'dibatalkan', 'bpjs_no_urut' => null, 'bpjs_error' => null, 'bpjs_synced_at' => now()]);
        });
    }

    /** Kirim (atau perbarui) data kunjungan/pelayanan ke PCare setelah pemeriksaan selesai. */
    public function kirimKunjungan(Kunjungan $k): void
    {
        if (! $k->bpjs_no_urut) {
            $this->daftarkan($k);
            $k->refresh();
        }

        $this->jalankan($k, 'gagal_kirim', function () use ($k) {
            $k->load(['pasien', 'poli', 'dokter', 'pemeriksaan', 'diagnosas.icd10', 'resep.items.obat', 'rujukan']);
            $pm = $k->pemeriksaan;
            if (! $pm) throw new PcareException('Pemeriksaan belum diisi.');

            $diag = $k->diagnosas->sortBy(fn ($d) => $d->jenis === 'primer' ? 0 : 1)->values();
            if ($diag->isEmpty()) throw new PcareException('Diagnosa belum diisi.');
            $rujukan = $pm->tindak_lanjut === 'rujuk' ? $k->rujukan()->first() : null;
            if ($pm->tindak_lanjut === 'rujuk' && (! $rujukan || ! $rujukan->isBpjs())) {
                throw new PcareException('Tindak lanjut rujuk: lengkapi data rujukan BPJS (spesialis & faskes tujuan) di tab Rujukan.');
            }
            if (! $this->client->simulasi() && ! $k->dokter->kd_dokter_bpjs) {
                throw new PcareException("Kode dokter BPJS untuk {$k->dokter->nama} belum diatur di Data Master → Dokter.");
            }

            [$sis, $dia] = array_pad(array_map('intval', explode('/', (string) $pm->tekanan_darah)), 2, 0);
            $terapiObat = $k->resep?->items->map(fn ($i) => "{$i->obat->nama} {$i->qty} {$i->obat->satuan} ({$i->aturan_pakai})")->join(', ');

            $body = [
                'noKunjungan' => $k->bpjs_no_kunjungan,
                'noKartu' => (string) $k->pasien->kartuBpjs(),
                'tglDaftar' => $k->tanggal->format('d-m-Y'),
                'kdPoli' => $k->poli->kd_poli_bpjs,
                'keluhan' => $pm->subjektif ?: $k->keluhan,
                'anamnesa' => $pm->subjektif,
                'kdSadar' => '01', // compos mentis
                'sistole' => $sis, 'diastole' => $dia,
                'beratBadan' => (float) $pm->berat_badan, 'tinggiBadan' => (float) $pm->tinggi_badan,
                'respRate' => (int) $pm->respirasi, 'heartRate' => (int) $pm->nadi, 'lingkarPerut' => 0,
                'suhu' => $pm->suhu !== null ? (string) $pm->suhu : null,
                'kdStatusPulang' => $rujukan ? '4' : '3', // 4 = rujuk vertikal, 3 = berobat jalan
                'tglPulang' => $k->tanggal->format('d-m-Y'),
                'kdDokter' => $k->dokter->kd_dokter_bpjs ?? (string) (100000 + $k->dokter->id),
                'kdDiag1' => $diag[0]->icd10->kode,
                'kdDiag2' => $diag[1]->icd10->kode ?? null,
                'kdDiag3' => $diag[2]->icd10->kode ?? null,
                'kdPoliRujukInternal' => null,
                'rujukLanjut' => $rujukan ? self::rujukLanjut($rujukan) : null,
                'kdTacc' => $rujukan?->kd_tacc ?? -1,
                'alasanTacc' => $rujukan && ($rujukan->kd_tacc ?? -1) > 0 ? $rujukan->alasan_tacc : null,
                'alergiMakan' => '00', 'alergiObat' => '00',
                'kdPrognosa' => '01',
                'terapiObat' => $terapiObat ?: null,
                'terapiNonObat' => $pm->plan,
                'bmhp' => null,
            ];

            $res = $k->bpjs_no_kunjungan ? $this->client->put('kunjungan', $body, $k->id) : $this->client->post('kunjungan', $body, $k->id);
            if (! $res->ok()) throw new PcareException($res->error());

            $k->update([
                'bpjs_status' => 'terkirim',
                'bpjs_no_kunjungan' => $res->field('noKunjungan') ?? $k->bpjs_no_kunjungan,
                'bpjs_error' => null,
                'bpjs_synced_at' => now(),
            ]);

            // Pada PCare, nomor rujukan = nomor kunjungan yang berstatus rujuk vertikal
            $rujukan?->update(['status' => 'terkirim', 'no_rujukan' => $k->bpjs_no_kunjungan, 'error' => null]);
        });
    }

    public static function rujukLanjut(\App\Models\Rujukan $r): array
    {
        $tgl = $r->tgl_est_rujuk?->format('d-m-Y');
        return $r->jenis === 'khusus'
            ? ['tglEstRujuk' => $tgl, 'kdppk' => $r->kd_ppk, 'subSpesialis' => null,
               'khusus' => ['kdKhusus' => $r->kd_khusus, 'kdSubSpesialis' => $r->kd_subspesialis, 'catatan' => $r->catatan]]
            : ['tglEstRujuk' => $tgl, 'kdppk' => $r->kd_ppk,
               'subSpesialis' => ['kdSubSpesialis1' => $r->kd_subspesialis, 'kdSarana' => $r->kd_sarana], 'khusus' => null];
    }

    /** Referensi untuk form rujukan (spesialis, subspesialis, sarana, khusus). */
    public function refRujukan(string $jenis, ?string $kode = null): array
    {
        $res = match ($jenis) {
            'spesialis' => $this->client->get('spesialis'),
            'subspesialis' => $this->client->get('spesialis/'.rawurlencode((string) $kode).'/subspesialis'),
            'sarana' => $this->client->get('spesialis/sarana'),
            'khusus' => $this->client->get('spesialis/khusus'),
            default => throw new PcareException('Jenis referensi rujukan tidak dikenal.'),
        };
        if (! $res->ok()) throw new PcareException($res->error());
        return $res->data['list'] ?? [];
    }

    /** Cari faskes rujukan tingkat lanjut (RS) yang tersedia untuk sub-spesialis/khusus pada tanggal tertentu. */
    public function cariFaskesRujukan(array $p): array
    {
        $tgl = \Illuminate\Support\Carbon::parse($p['tgl'])->format('d-m-Y');
        $path = ($p['jenis'] ?? 'spesialis') === 'khusus'
            ? (in_array($p['kd_khusus'] ?? '', ['THA', 'HEM'], true)
                ? sprintf('spesialis/rujuk/khusus/%s/subspesialis/%s/noKartu/%s/tglEstRujuk/%s', $p['kd_khusus'], $p['kd_subspesialis'] ?? '', $p['no_kartu'], $tgl)
                : sprintf('spesialis/rujuk/khusus/%s/noKartu/%s/tglEstRujuk/%s', $p['kd_khusus'], $p['no_kartu'], $tgl))
            : sprintf('spesialis/rujuk/subspesialis/%s/sarana/%s/tglEstRujuk/%s', $p['kd_subspesialis'], ($p['kd_sarana'] ?? null) ?: '0', $tgl);

        $res = $this->client->get($path);
        if ($res->code === 204 || ($res->ok() && empty($res->data['list']))) return [];
        if (! $res->ok()) throw new PcareException($res->error());
        return $res->data['list'];
    }

    /**
     * Riwayat kunjungan peserta dari PCare untuk ditampilkan (baca saja, tidak disimpan).
     *
     * @return list<array<string, mixed>>
     *
     * @throws PcareException
     */
    public function riwayatKunjungan(Pasien $pasien): array
    {
        $noKartu = (string) $pasien->kartuBpjs();
        if (! preg_match('/^\d{13}$/', $noKartu)) {
            throw new PcareException('Nomor kartu BPJS pasien belum diisi / tidak 13 digit.');
        }

        $res = $this->client->get("kunjungan/peserta/$noKartu");
        if (in_array($res->code, [204, 404], true)) {
            return [];
        }
        if (! $res->ok()) {
            throw new PcareException($res->error());
        }

        return collect($res->data['list'] ?? [])->map(fn (array $r) => [
            'tanggal' => data_get($r, 'tglKunjungan'),
            'faskes' => data_get($r, 'providerPelayanan.nmProvider'),
            'poli' => data_get($r, 'poli.nmPoli'),
            'keluhan' => data_get($r, 'keluhan'),
            'diagnosa' => collect([1, 2, 3])->filter(fn ($i) => filled(data_get($r, "diagnosa$i.kdDiag")))
                ->map(fn ($i) => data_get($r, "diagnosa$i.kdDiag").' - '.data_get($r, "diagnosa$i.nmDiag"))->values()->all(),
            'tensi' => data_get($r, 'sistole') ? data_get($r, 'sistole').'/'.data_get($r, 'diastole') : null,
            'nadi' => data_get($r, 'heartRate') ?: null,
            'napas' => data_get($r, 'respRate') ?: null,
            'berat' => data_get($r, 'beratBadan') ?: null,
            'tinggi' => data_get($r, 'tinggiBadan') ?: null,
            'dokter' => data_get($r, 'dokter.nmDokter'),
            'rujukan' => collect([data_get($r, 'providerRujukLanjut.nmProvider'), data_get($r, 'poliRujukLanjut.nmPoli')])->filter()->implode(' · ') ?: null,
            'status' => data_get($r, 'statusPulang.nmStatusPulang'),
        ])->values()->all();
    }

    public function referensi(string $jenis): array
    {
        $res = match ($jenis) {
            'dokter' => $this->client->get('dokter/0/100'),
            'poli' => $this->client->get('poli/fktp/0/100'),
            default => throw new PcareException('Jenis referensi tidak dikenal.'),
        };
        if (! $res->ok()) throw new PcareException($res->error());
        return $res->data['list'] ?? [];
    }

    /** Jalankan aksi; bila gagal, simpan status & pesan galat pada kunjungan lalu lempar ulang. */
    private function jalankan(Kunjungan $k, ?string $statusGagal, callable $aksi): void
    {
        try {
            $aksi();
        } catch (PcareException $e) {
            $k->update(['bpjs_status' => $statusGagal, 'bpjs_error' => $e->getMessage()]);
            throw $e;
        }
    }
}
