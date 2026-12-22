<?php

namespace App\Services\Bpjs;

use App\Models\Kunjungan;

/**
 * Klien WS Antrean FKTP milik BPJS (faskes → BPJS): melaporkan antrean dari loket,
 * status kehadiran saat dipanggil, dan pembatalan, agar tampil di aplikasi Mobile JKN.
 * Catatan: pada WS ini metadata.code 200 = berhasil, 201 = gagal.
 */
class AntreanFktpService
{
    public function __construct(private PcareClient $client) {}

    public function client(): PcareClient
    {
        return $this->client;
    }

    public function aktif(): bool
    {
        $outlet = \App\Models\Outlet::aktif();

        return (bool) config('bpjs.auto_sync', true) && $outlet->modul('bpjs') && $outlet->modul('antrol');
    }

    /** Laporkan antrean yang dibuat di loket (pasien BPJS). */
    public function tambah(Kunjungan $k): void
    {
        $this->jalankan($k, 'gagal', function () use ($k) {
            $k->loadMissing(['pasien', 'poli', 'dokter']);
            $noKartu = $this->noKartu($k);
            if (! $k->poli->kd_poli_bpjs) throw new PcareException("Kode poli BPJS untuk {$k->poli->nama} belum diatur.");

            $this->kirim('antrean/add', [
                'nomorkartu' => $noKartu,
                'nik' => (string) $k->pasien->nik,
                'nohp' => (string) $k->pasien->telepon,
                'kodepoli' => $k->poli->kd_poli_bpjs,
                'namapoli' => $k->poli->nama,
                'norm' => $k->pasien->no_rm,
                'tanggalperiksa' => $k->tanggal->format('Y-m-d'),
                'kodedokter' => JknAntreanService::kodeDokter($k->dokter),
                'namadokter' => $k->dokter->nama,
                'jampraktek' => (string) ($k->jam_praktek ?? $k->dokter->jam_praktek),
                'nomorantrean' => $k->kode_antrian,
                'angkaantrean' => $k->no_antrian,
                'keterangan' => JknAntreanService::KETERANGAN,
            ], $k);

            $k->update(['bpjs_antrean' => 'terkirim', 'bpjs_antrean_error' => null]);
        });
    }

    /** Status kehadiran: 1 = hadir, 2 = tidak hadir. */
    public function panggil(Kunjungan $k, int $status): void
    {
        $this->jalankan($k, null, function () use ($k, $status) {
            $k->loadMissing(['pasien', 'poli']);
            $this->kirim('antrean/panggil', [
                'tanggalperiksa' => $k->tanggal->format('Y-m-d'),
                'kodepoli' => $k->poli->kd_poli_bpjs,
                'nomorkartu' => $this->noKartu($k),
                'status' => $status,
                'waktu' => (int) round(microtime(true) * 1000),
            ], $k);
            $k->update(['bpjs_antrean_error' => null]);
        });
    }

    public function batal(Kunjungan $k, string $alasan): void
    {
        $this->jalankan($k, null, function () use ($k, $alasan) {
            $k->loadMissing(['pasien', 'poli']);
            $this->kirim('antrean/batal', [
                'tanggalperiksa' => $k->tanggal->format('Y-m-d'),
                'kodepoli' => $k->poli->kd_poli_bpjs,
                'nomorkartu' => $this->noKartu($k),
                'alasan' => $alasan,
            ], $k);
            $k->update(['bpjs_antrean_error' => null]);
        });
    }

    private function kirim(string $path, array $body, Kunjungan $k): void
    {
        $res = $this->client->post($path, $body, $k->id);
        if ($res->http >= 400 || $res->code !== 200) throw new PcareException($res->error());
    }

    private function noKartu(Kunjungan $k): string
    {
        $no = preg_replace('/\D/', '', (string) $k->pasien->no_kartu);
        if (strlen($no) !== 13) throw new PcareException('Nomor kartu BPJS pasien belum diisi / tidak 13 digit.');
        return $no;
    }

    private function jalankan(Kunjungan $k, ?string $statusGagal, callable $aksi): void
    {
        try {
            $aksi();
        } catch (PcareException $e) {
            $k->update(['bpjs_antrean_error' => $e->getMessage()] + ($statusGagal ? ['bpjs_antrean' => $statusGagal] : []));
            throw $e;
        }
    }
}
