<?php

namespace App\Services\Sinkron;

use App\Models\Outlet;
use App\Models\SinkronAntrean;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Pencatat perubahan data untuk hibrid cloud. Hanya aktif bila server ini berperan "outlet"
 * (KLINIK_PERAN=outlet) dan outlet pemilik data mengaktifkan setelan "Hibrid cloud".
 * Dipanggil dari trait HasGlobalId setiap model disimpan / dihapus. Data master (SkemaSinkron::MASTER) dikelola pusat, tidak dicatat.
 */
class AntreanSinkron
{
    private static bool $dijeda = false;

    public static function serverOutlet(): bool
    {
        return config('klinik.peran') === 'outlet';
    }

    public static function catat(Model $model, string $aksi): void
    {
        if (self::$dijeda || ! self::serverOutlet() || empty($model->uuid) || in_array($model->getTable(), SkemaSinkron::MASTER, true)) {
            return;
        }
        $outlet = self::outletPemilik($model);
        if (! $outlet?->isHibrid()) {
            return;
        }

        $tertunda = SinkronAntrean::tertunda()->where('outlet_id', $outlet->id)
            ->where('tabel', $model->getTable())->where('uuid', $model->uuid)->first();
        if ($tertunda) {
            $tertunda->increment('versi', 1, ['aksi' => $aksi, 'berubah_at' => now()]);

            return;
        }
        SinkronAntrean::create(['outlet_id' => $outlet->id, 'tabel' => $model->getTable(), 'uuid' => $model->uuid, 'aksi' => $aksi, 'berubah_at' => now()]);
    }

    /** Permintaan HTTP server lokal ke pusat: token outlet + laporan jumlah antrean tertunda (untuk layar Status Sinkron pusat). */
    public static function http(int $timeout = 30): PendingRequest
    {
        return Http::withToken((string) config('klinik.sinkron_token'))->acceptJson()->timeout($timeout)
            ->withHeaders(['X-Sinkron-Tertunda' => (string) SinkronAntrean::tertunda()->count()]);
    }

    /** URL API pusat, mis. https://cloud/klinik/api/sinkron/kirim. */
    public static function url(string $jalur): string
    {
        return rtrim((string) config('klinik.pusat_url'), '/').'/api/sinkron/'.$jalur;
    }

    /**
     * Jalankan tanpa mencatat ke antrean, mis. saat menerapkan data kiriman pusat agar tidak memantul balik.
     *
     * @template T
     *
     * @param  callable(): T  $proses
     * @return T
     */
    public static function tanpaCatat(callable $proses): mixed
    {
        $sebelumnya = self::$dijeda;
        self::$dijeda = true;
        try {
            return $proses();
        } finally {
            self::$dijeda = $sebelumnya;
        }
    }

    /** Outlet pemilik data: kolom outlet_id bila ada, selain itu outlet yang dilayani server ini. */
    private static function outletPemilik(Model $model): ?Outlet
    {
        if ($model instanceof Outlet) {
            return $model;
        }
        $aktif = Outlet::aktif();
        $outletId = $model->getAttribute('outlet_id');

        return $outletId === null || (int) $outletId === $aktif->id ? $aktif : Outlet::find($outletId);
    }
}
