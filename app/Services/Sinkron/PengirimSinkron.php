<?php

namespace App\Services\Sinkron;

use App\Models\SinkronAntrean;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Server lokal outlet → pusat. Mengirim antrean sinkron per batch (urut terlama) ke API pusat.
 * Kegagalan (cloud mati, internet putus, data ditolak) dibiarkan tertunda dan dicoba lagi oleh penjadwal.
 */
class PengirimSinkron
{
    public const UKURAN_BATCH = 100;

    /**
     * Kirim satu batch.
     *
     * @return array{dikirim: int, diterima: int, gagal: int, galat: ?string}
     */
    public function kirimBatch(): array
    {
        // Data baru lebih dulu (induk sebelum anak menurut id); data yang berulang kali gagal di belakang agar tidak menahan antrean
        $antrean = SinkronAntrean::tertunda()->orderBy('percobaan')->orderBy('id')->limit(self::UKURAN_BATCH)->get();
        if ($antrean->isEmpty()) {
            return ['dikirim' => 0, 'diterima' => 0, 'gagal' => 0, 'galat' => null];
        }
        if (blank(config('klinik.pusat_url')) || blank(config('klinik.sinkron_token'))) {
            return $this->gagalSemua($antrean, 'KLINIK_PUSAT_URL / KLINIK_SINKRON_TOKEN belum diisi di .env server lokal.');
        }

        // Baris yang gagal disusun ditandai sendiri; tidak boleh menahan baris lain di antrean
        $item = [];
        foreach ($antrean as $a) {
            try {
                $item[] = $this->paket($a);
            } catch (Throwable $e) {
                SinkronAntrean::whereKey($a->id)->update(['percobaan' => DB::raw('percobaan + 1'), 'galat' => mb_substr('Gagal disusun: '.$e->getMessage(), 0, 255)]);
            }
        }
        if (! $item) {
            return ['dikirim' => 0, 'diterima' => 0, 'gagal' => $antrean->count(), 'galat' => 'Semua data batch gagal disusun; lihat Status Sinkron.'];
        }
        try {
            $respons = AntreanSinkron::http()->post(AntreanSinkron::url('kirim'), ['item' => $item]);
        } catch (ConnectionException) {
            return $this->gagalSemua($antrean, 'Pusat tidak terjangkau (cloud / internet bermasalah).');
        }
        if (! $respons->successful()) {
            return $this->gagalSemua($antrean, 'Pusat menolak ('.$respons->status().'): '.mb_substr((string) ($respons->json('pesan') ?? $respons->json('message') ?? $respons->body()), 0, 200));
        }

        $versi = $antrean->mapWithKeys(fn (SinkronAntrean $a) => [$a->uuid => $a]);
        $diterima = 0;
        foreach ((array) $respons->json('diterima', []) as $uuid) {
            if ($a = $versi[$uuid] ?? null) {
                // Data yang berubah lagi selama pengiriman tetap tertunda untuk dikirim ulang
                $diterima += SinkronAntrean::whereKey($a->id)->where('versi', $a->versi)->update(['terkirim_at' => now(), 'galat' => null]);
            }
        }
        $gagal = 0;
        foreach ((array) $respons->json('gagal', []) as $g) {
            if ($a = $versi[$g['uuid'] ?? ''] ?? null) {
                $gagal++;
                SinkronAntrean::whereKey($a->id)->update(['percobaan' => DB::raw('percobaan + 1'), 'galat' => mb_substr((string) ($g['galat'] ?? 'Ditolak pusat'), 0, 255)]);
            }
        }

        return ['dikirim' => $antrean->count(), 'diterima' => $diterima, 'gagal' => $gagal, 'galat' => null];
    }

    /**
     * Isi satu baris untuk dikirim: kolom apa adanya, foreign key diganti uuid baris induknya.
     *
     * @return array{tabel: string, uuid: string, aksi: string, data: array<string, mixed>|null}
     */
    public function paket(SinkronAntrean $a): array
    {
        $baris = $a->aksi === 'simpan' ? DB::table($a->tabel)->where('uuid', $a->uuid)->first() : null;
        if (! $baris) {
            return ['tabel' => $a->tabel, 'uuid' => $a->uuid, 'aksi' => 'hapus', 'data' => null];
        }

        return ['tabel' => $a->tabel, 'uuid' => $a->uuid, 'aksi' => 'simpan', 'data' => SkemaSinkron::keUuid($a->tabel, (array) $baris)];
    }

    /**
     * @param  Collection<int, SinkronAntrean>  $antrean
     * @return array{dikirim: int, diterima: int, gagal: int, galat: string}
     */
    private function gagalSemua(Collection $antrean, string $galat): array
    {
        SinkronAntrean::whereKey($antrean->modelKeys())->update(['percobaan' => DB::raw('percobaan + 1'), 'galat' => $galat]);

        return ['dikirim' => 0, 'diterima' => 0, 'gagal' => $antrean->count(), 'galat' => $galat];
    }
}
