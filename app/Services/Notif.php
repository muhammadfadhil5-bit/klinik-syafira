<?php

namespace App\Services;

use App\Events\NotifikasiDikirim;
use App\Models\Kunjungan;
use App\Models\Notifikasi;
use App\Models\Outlet;
use Illuminate\Support\Facades\DB;

/**
 * Kirim notifikasi realtime ke peran di outlet aktif atau ke satu pengguna.
 *
 * Disimpan ke database lalu disiarkan lewat Reverb setelah transaksi berhasil. Bila server WebSocket mati,
 * pelayanan tetap berjalan (kegagalan siaran hanya dilaporkan) dan notifikasi tetap terlihat saat halaman dimuat.
 */
class Notif
{
    /**
     * @param  string|list<string>  $roles
     * @param  array{pesan?: string|null, url?: string|null, level?: string}  $opsi
     */
    public static function peran(string|array $roles, string $jenis, string $judul, array $opsi = []): void
    {
        foreach ((array) $roles as $role) {
            self::kirim(['role' => $role, 'user_id' => null], $jenis, $judul, $opsi);
        }
    }

    /** @param  array{pesan?: string|null, url?: string|null, level?: string}  $opsi */
    public static function pengguna(?int $userId, string $jenis, string $judul, array $opsi = []): void
    {
        if ($userId) {
            self::kirim(['role' => null, 'user_id' => $userId], $jenis, $judul, $opsi);
        }
    }

    /** Pasien baru masuk antrean poli: ke akun dokter tujuan (bila tertaut) atau ke semua dokter outlet, dan ke perawat. */
    public static function pasienMasuk(Kunjungan $kunjungan): void
    {
        $kunjungan->loadMissing(['pasien', 'poli', 'dokter']);
        $opsi = ['pesan' => $kunjungan->poli->nama.' · '.$kunjungan->kode_antrian.($kunjungan->keluhan ? ' · '.$kunjungan->keluhan : ''), 'url' => route('pemeriksaan.edit', $kunjungan)];
        $judul = 'Pasien baru: '.$kunjungan->pasien->nama;
        $kunjungan->dokter->user_id
            ? self::pengguna($kunjungan->dokter->user_id, 'antrean', $judul, $opsi)
            : self::peran('dokter', 'antrean', $judul, $opsi);
        self::peran('perawat', 'antrean', $judul, $opsi);
    }

    /**
     * @param  array{role: string|null, user_id: int|null}  $tujuan
     * @param  array{pesan?: string|null, url?: string|null, level?: string}  $opsi
     */
    private static function kirim(array $tujuan, string $jenis, string $judul, array $opsi): void
    {
        rescue(function () use ($tujuan, $jenis, $judul, $opsi): void {
            $n = Notifikasi::create($tujuan + [
                'outlet_id' => Outlet::aktif()->id, 'jenis' => $jenis, 'judul' => mb_substr($judul, 0, 150),
                'pesan' => isset($opsi['pesan']) ? mb_substr($opsi['pesan'], 0, 255) : null,
                'url' => $opsi['url'] ?? null, 'level' => $opsi['level'] ?? 'info',
            ]);
            // broadcast() baru mengirim saat PendingBroadcast dihancurkan, jadi harus terjadi di dalam rescue (bukan dikembalikan)
            DB::afterCommit(fn () => rescue(function () use ($n): void {
                broadcast(new NotifikasiDikirim($n));
            }, report: false));
        });
    }
}
