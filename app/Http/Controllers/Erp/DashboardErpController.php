<?php

namespace App\Http\Controllers\Erp;

use App\Models\Aset;
use App\Models\Kunjungan;
use App\Models\Obat;
use App\Models\Pegawai;
use App\Models\Pembayaran;
use App\Models\Pembelian;
use App\Services\Erp\LaporanKeuangan;
use App\Services\Erp\Piutang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Dashboard eksekutif ERP: kinerja per outlet dan konsolidasi organisasi. */
class DashboardErpController extends ErpController
{
    public function __invoke(Request $request)
    {
        [$ids, $label] = $this->lingkup($request);
        [$dari, $sampai] = $this->periode($request);
        $lk = new LaporanKeuangan($ids);
        $lr = $lk->labaRugi($dari->toDateString(), $sampai->toDateString());
        $nr = $lk->neraca($sampai->toDateString());
        $kas = $nr['aset']->whereIn('kode_sistem', ['kas', 'bank'])->sum('saldo');

        $outlets = $request->user()->outletDiizinkan()->whereIn('id', $ids)->values();
        $perOutlet = $outlets->map(function ($o) use ($dari, $sampai) {
            $l = (new LaporanKeuangan([$o->id]))->labaRugi($dari->toDateString(), $sampai->toDateString());
            return [
                'outlet' => $o,
                'kunjungan' => Kunjungan::semuaOutlet()->where('outlet_id', $o->id)->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])->where('status', '!=', 'batal')->count(),
                'pendapatan' => $l['total_pendapatan'], 'beban' => $l['total_beban'], 'laba' => $l['laba'],
                'piutang' => Piutang::saldo([$o->id]),
                'hutang' => (float) Pembelian::semuaOutlet()->where('outlet_id', $o->id)->where('status', 'diterima')->sum(DB::raw('GREATEST(total - dibayar - retur_total, 0)')),
                'persediaan' => (float) Obat::semuaOutlet()->where('outlet_id', $o->id)->sum(DB::raw('stok * harga_beli')),
            ];
        });

        $harian = Pembayaran::semuaOutlet()->whereIn('outlet_id', $ids)->whereBetween('created_at', [$dari->copy()->startOfDay(), $sampai->copy()->endOfDay()])
            ->selectRaw('DATE(created_at) d, SUM(total) n')->groupBy('d')->orderBy('d')->pluck('n', 'd');

        $peringatan = [
            'hutang_jatuh_tempo' => Pembelian::semuaOutlet()->whereIn('outlet_id', $ids)->where('status', 'diterima')->whereRaw('(total - dibayar - retur_total) > 0.009')
                ->whereDate('jatuh_tempo', '<=', today()->addDays(7))->count(),
            'obat_menipis' => Obat::semuaOutlet()->whereIn('outlet_id', $ids)->where('is_active', true)->whereColumn('stok', '<=', 'stok_minimal')->count(),
            'obat_kedaluwarsa' => Obat::semuaOutlet()->whereIn('outlet_id', $ids)->where('stok', '>', 0)->whereDate('expired_at', '<=', today()->addMonths(3))->count(),
            'izin_pegawai' => Pegawai::semuaOutlet()->whereIn('outlet_id', $ids)->active()->where(fn ($q) => $q->whereDate('str_berlaku', '<=', today()->addDays(90))->orWhereDate('sip_berlaku', '<=', today()->addDays(90)))->count(),
            'aset_rusak' => Aset::semuaOutlet()->whereIn('outlet_id', $ids)->where('is_active', true)->where('kondisi', '!=', 'baik')->count(),
        ];

        return view('erp.dashboard', compact('label', 'dari', 'sampai', 'lr', 'nr', 'kas', 'perOutlet', 'harian', 'peringatan'));
    }
}
