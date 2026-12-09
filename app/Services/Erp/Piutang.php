<?php

namespace App\Services\Erp;

use App\Models\Pembayaran;
use App\Models\PelunasanPiutang;
use App\Models\Penjamin;
use App\Models\RawatInap;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Piutang penjamin = bagian tagihan yang ditanggung penjamin dikurangi pelunasan klaim. */
class Piutang
{
    /** @param int[] $outletIds */
    public static function perPenjamin(array $outletIds): Collection
    {
        $tagih = Pembayaran::semuaOutlet()->whereIn('pembayarans.outlet_id', $outletIds)->where('ditanggung_penjamin', '>', 0)
            ->join('kunjungans', 'kunjungans.id', '=', 'pembayarans.kunjungan_id')
            ->groupBy('kunjungans.penjamin_id')
            ->selectRaw('kunjungans.penjamin_id, COUNT(*) jml, SUM(ditanggung_penjamin) tagihan, MIN(pembayarans.created_at) tertua,
                SUM(CASE WHEN pembayarans.created_at < ? THEN ditanggung_penjamin ELSE 0 END) lewat30,
                SUM(CASE WHEN pembayarans.created_at < ? THEN ditanggung_penjamin ELSE 0 END) lewat60', [now()->subDays(30), now()->subDays(60)])
            ->get()->keyBy('penjamin_id');
        // Tagihan rawat inap yang ditanggung penjamin (dihitung sejak tanggal pelunasan)
        $ranap = RawatInap::semuaOutlet()->whereIn('outlet_id', $outletIds)->where('status', 'lunas')->where('ditanggung_penjamin', '>', 0)
            ->groupBy('penjamin_id')
            ->selectRaw('penjamin_id, COUNT(*) jml, SUM(ditanggung_penjamin) tagihan, MIN(lunas_at) tertua,
                SUM(CASE WHEN lunas_at < ? THEN ditanggung_penjamin ELSE 0 END) lewat30,
                SUM(CASE WHEN lunas_at < ? THEN ditanggung_penjamin ELSE 0 END) lewat60', [now()->subDays(30), now()->subDays(60)])
            ->get();
        foreach ($ranap as $r) {
            if ($t = $tagih[$r->penjamin_id] ?? null) {
                foreach (['jml', 'tagihan', 'lewat30', 'lewat60'] as $f) $t->$f = (float) $t->$f + (float) $r->$f;
            } else {
                $tagih[$r->penjamin_id] = $r;
            }
        }
        $lunas = PelunasanPiutang::semuaOutlet()->whereIn('outlet_id', $outletIds)->groupBy('penjamin_id')
            ->selectRaw('penjamin_id, SUM(jumlah) diterima, SUM(selisih) selisih')->get()->keyBy('penjamin_id');

        return Penjamin::whereIn('id', $tagih->keys()->merge($lunas->keys()))->orderBy('nama')->get()->map(function ($p) use ($tagih, $lunas) {
            $t = $tagih[$p->id] ?? null;
            $l = $lunas[$p->id] ?? null;
            $p->jml = (int) ($t->jml ?? 0);
            $p->tagihan = (float) ($t->tagihan ?? 0);
            $p->diterima = (float) ($l->diterima ?? 0);
            $p->selisih = (float) ($l->selisih ?? 0);
            $p->saldo = $p->tagihan - $p->diterima - $p->selisih;
            // Umur piutang (FIFO): pelunasan dianggap melunasi tagihan tertua lebih dulu
            $terbayar = $p->diterima + $p->selisih;
            $p->umur60 = max(0, (float) ($t->lewat60 ?? 0) - $terbayar);
            $p->umur30 = max(0, (float) ($t->lewat30 ?? 0) - $terbayar - $p->umur60);
            $p->umur0 = max(0, $p->saldo - $p->umur30 - $p->umur60);
            return $p;
        });
    }

    public static function saldo(array $outletIds): float
    {
        return (float) static::perPenjamin($outletIds)->sum('saldo');
    }
}
