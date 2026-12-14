<?php

namespace App\Services;

use App\Models\Kunjungan;
use App\Models\OrderPenunjang;
use App\Models\Outlet;
use App\Models\Tindakan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Order & hasil pemeriksaan penunjang (laboratorium / radiologi).
 *
 * Alur: dokter memesan saat pemeriksaan → petugas lab/radiologi memproses & mengisi hasil → validasi (selesai).
 * Tarif dikunci saat order dibuat (penjamin & poli kunjungan) dan ditagihkan di kasir bersama tindakan.
 */
class Penunjang
{
    /** Layanan lab/radiologi aktif di outlet. */
    public static function aktif(string $jenis): bool
    {
        return isset(OrderPenunjang::LAYANAN[$jenis]) && Outlet::aktif()->punyaLayanan(OrderPenunjang::LAYANAN[$jenis]);
    }

    /** Total biaya penunjang yang ditagihkan untuk satu kunjungan (order batal tidak dihitung). */
    public static function totalKunjungan(Kunjungan $kunjungan): float
    {
        return (float) DB::table('order_penunjang_items')
            ->join('order_penunjangs', 'order_penunjangs.id', '=', 'order_penunjang_items.order_penunjang_id')
            ->where('order_penunjangs.kunjungan_id', $kunjungan->id)->where('order_penunjangs.status', '!=', 'batal')
            ->sum('order_penunjang_items.tarif');
    }

    /**
     * Sinkronkan order yang masih "diminta" dari isian dokter: satu order per jenis berisi item terpilih.
     * Order yang sudah diproses/selesai tidak diubah; item yang sudah ada di order tersebut tidak dipesan ulang.
     *
     * @param  array<string, array{items?: array<int, int|string>, cito?: bool, catatan?: string|null}>  $isian
     */
    public function sinkronDariPemeriksaan(Kunjungan $kunjungan, array $isian): void
    {
        foreach (array_keys(OrderPenunjang::JENIS) as $jenis) {
            if (! array_key_exists($jenis, $isian)) {
                continue;
            }
            $ids = collect($isian[$jenis]['items'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->values();

            $berjalan = OrderPenunjang::with('items')->where('kunjungan_id', $kunjungan->id)->jenis($jenis)
                ->whereIn('status', ['diproses', 'selesai'])->get();
            $sudahDiproses = $berjalan->flatMap->items->pluck('tindakan_id')->all();
            $ids = $ids->reject(fn ($id) => in_array($id, $sudahDiproses, true))->values();

            $draf = OrderPenunjang::where('kunjungan_id', $kunjungan->id)->jenis($jenis)->where('status', 'diminta')->lockForUpdate()->first();

            if ($ids->isEmpty()) {
                $draf?->delete();

                continue;
            }
            if (! self::aktif($jenis)) {
                throw ValidationException::withMessages(['penunjang' => 'Layanan '.OrderPenunjang::JENIS[$jenis].' tidak aktif di outlet ini.']);
            }

            $master = Tindakan::active()->penunjang($jenis)->whereIn('id', $ids)->get()->keyBy('id');
            if ($master->count() !== $ids->count()) {
                throw ValidationException::withMessages(['penunjang' => 'Ada pemeriksaan '.OrderPenunjang::JENIS[$jenis].' yang tidak valid atau tidak aktif.']);
            }

            $orderBaru = $draf === null;
            $draf ??= OrderPenunjang::create([
                'kunjungan_id' => $kunjungan->id, 'jenis' => $jenis, 'no_order' => OrderPenunjang::nomorBaru($jenis),
                'status' => 'diminta', 'dokter_id' => $kunjungan->dokter_id, 'diminta_oleh' => Auth::id(),
            ]);
            $draf->update(['cito' => (bool) ($isian[$jenis]['cito'] ?? false), 'catatan_klinis' => $isian[$jenis]['catatan'] ?? null]);

            $tarif = Tarif::kunjungan($kunjungan);
            $lama = $draf->items()->get()->keyBy('tindakan_id');
            $draf->items()->whereNotIn('tindakan_id', $ids)->delete();
            foreach ($ids as $id) {
                if (! $lama->has($id)) {
                    $draf->items()->create(['tindakan_id' => $id, 'tarif' => $tarif->tindakan($master[$id])]);
                }
            }

            if ($orderBaru) {
                $cito = ! empty($isian[$jenis]['cito']);
                Notif::peran([$jenis === 'lab' ? 'analis' : 'radiografer', 'perawat'], 'penunjang',
                    ($cito ? 'CITO — ' : '').'Order '.OrderPenunjang::JENIS[$jenis].': '.$kunjungan->pasien()->value('nama'), [
                        'pesan' => $master->pluck('nama')->implode(', '), 'url' => route('penunjang.show', [$jenis, $draf]), 'level' => $cito ? 'darurat' : 'info',
                    ]);
            }
        }
    }

    /** Hitung ulang tarif order yang belum dibayar (dipakai saat kasir mengganti penjamin). */
    public function hargaUlang(Kunjungan $kunjungan): void
    {
        // Pemeriksaan bagian paket MCU sudah termasuk harga paket (tarif item 0)
        if ($kunjungan->poli()->value('mcu')) {
            return;
        }
        $tarif = Tarif::kunjungan($kunjungan);
        foreach (OrderPenunjang::with('items.tindakan')->where('kunjungan_id', $kunjungan->id)->ditagih()->get() as $order) {
            foreach ($order->items as $item) {
                $item->update(['tarif' => $tarif->tindakan($item->tindakan)]);
            }
        }
    }
}
