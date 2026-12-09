<?php

namespace App\Http\Controllers\Erp;

use App\Models\Obat;
use App\Models\ObatMutasi;
use App\Models\Outlet;
use App\Models\Pembelian;
use App\Models\PembelianItem;
use App\Models\PermintaanBeli;
use App\Models\ReturPembelian;
use App\Models\Supplier;
use App\Models\TransferStok;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Analitik Rantai Pasok (SCM): pipeline pengadaan, perencanaan kebutuhan/ROP 30 hari, & evaluasi kinerja supplier. */
class RantaiPasokController extends ErpController
{
    public function __invoke(Request $request)
    {
        $outlet = Outlet::aktif();
        $dari30 = now()->subDays(30);

        // Konsumsi 30 hari terakhir per obat (keluar resep / rawat inap)
        $konsumsi = ObatMutasi::query()
            ->where('qty', '<', 0)
            ->whereIn('jenis', ['keluar'])
            ->where('created_at', '>=', $dari30)
            ->groupBy('obat_id')
            ->selectRaw('obat_id, SUM(ABS(qty)) as total_keluar')
            ->pluck('total_keluar', 'obat_id');

        // Qty yang sedang dipesan pada PO aktif (status = dipesan)
        $onOrder = PembelianItem::query()
            ->join('pembelians', 'pembelians.id', '=', 'pembelian_items.pembelian_id')
            ->where('pembelians.outlet_id', $outlet->id)
            ->where('pembelians.status', 'dipesan')
            ->groupBy('pembelian_items.obat_id')
            ->selectRaw('pembelian_items.obat_id, SUM(pembelian_items.qty) as jml')
            ->pluck('jml', 'obat_id');

        $avgLeadTime = max(1, (int) round((float) (Supplier::active()->avg('lead_time_hari') ?: 3)));

        $perencanaan = Obat::active()->orderBy('nama')->get()->map(function (Obat $obat) use ($konsumsi, $onOrder, $avgLeadTime): array {
            $keluar30 = (int) ($konsumsi[$obat->id] ?? 0);
            $avgHarian = round($keluar30 / 30, 2);
            $sedangDipesan = (int) ($onOrder[$obat->id] ?? 0);
            $safety = max((int) $obat->stok_minimal, (int) ceil($avgHarian * 3));
            $rop = max((int) $obat->stok_minimal, (int) ceil($avgHarian * $avgLeadTime) + $safety);
            $dos = $avgHarian > 0 ? (int) floor($obat->stok / $avgHarian) : null;
            $target = max($rop + (int) ceil($avgHarian * 14), (int) $obat->stok_minimal * 2);
            $saran = max(0, $target - (int) $obat->stok - $sedangDipesan);

            $status = match (true) {
                $obat->stok <= 0 => ['Habis', 'rose', 0],
                $obat->stok <= $obat->stok_minimal => ['Kritis', 'rose', 1],
                $obat->stok <= $rop => ['Perlu Pesan', 'amber', 2],
                default => ['Aman', 'emerald', 3],
            };

            return [
                'obat' => $obat,
                'keluar_30' => $keluar30,
                'avg_harian' => $avgHarian,
                'dos' => $dos,
                'rop' => $rop,
                'on_order' => $sedangDipesan,
                'saran' => $saran,
                'status' => $status[0],
                'warna' => $status[1],
                'urutan' => $status[2],
            ];
        })->sortBy(['urutan', fn (array $r): int => $r['dos'] ?? 9999])->values();

        // Evaluasi kinerja supplier: volume, rata-rata lead time aktual, retur, & sisa hutang
        $poStats = Pembelian::query()
            ->where('status', 'diterima')
            ->groupBy('supplier_id')
            ->selectRaw('supplier_id, COUNT(*) as jml_po, SUM(total) as total_beli, SUM(GREATEST(total - dibayar - retur_total, 0)) as sisa_hutang, AVG(DATEDIFF(tanggal_terima, tanggal)) as avg_lead')
            ->get()->keyBy('supplier_id');

        $returStats = ReturPembelian::query()
            ->groupBy('supplier_id')
            ->selectRaw('supplier_id, COUNT(*) as jml_retur, SUM(total) as total_retur')
            ->get()->keyBy('supplier_id');

        $kinerjaSupplier = Supplier::orderByDesc('is_active')->orderBy('nama')->get()->map(function (Supplier $s) use ($poStats, $returStats): array {
            $po = $poStats[$s->id] ?? null;
            $rt = $returStats[$s->id] ?? null;
            $avgLead = $po?->avg_lead !== null ? round((float) $po->avg_lead, 1) : null;

            return [
                'supplier' => $s,
                'jml_po' => (int) ($po->jml_po ?? 0),
                'total_beli' => (float) ($po->total_beli ?? 0),
                'sisa_hutang' => (float) ($po->sisa_hutang ?? 0),
                'avg_lead' => $avgLead,
                'tepat_waktu' => $avgLead === null ? null : $avgLead <= $s->lead_time_hari,
                'jml_retur' => (int) ($rt->jml_retur ?? 0),
                'total_retur' => (float) ($rt->total_retur ?? 0),
            ];
        })->sortByDesc('total_beli')->values();

        $pipeline = [
            'pr_menunggu' => PermintaanBeli::where('status', 'diajukan')->count(),
            'pr_siap_po' => PermintaanBeli::where('status', 'disetujui')->count(),
            'po_aktif' => Pembelian::where('status', 'dipesan')->count(),
            'po_nilai' => (float) Pembelian::where('status', 'dipesan')->sum('total'),
            'transfer_aktif' => TransferStok::where('status', 'dikirim')
                ->where(fn ($q) => $q->where('outlet_asal_id', $outlet->id)->orWhere('outlet_tujuan_id', $outlet->id))
                ->count(),
            'perlu_pesan' => $perencanaan->where('urutan', '<=', 2)->count(),
            'mendekati_ed' => Obat::active()->where('stok', '>', 0)->whereNotNull('expired_at')->whereDate('expired_at', '<=', today()->addMonths(3))->count(),
        ];

        $filterStatus = $request->query('filter');
        $daftarPerencanaan = $filterStatus === 'perlu'
            ? $perencanaan->where('urutan', '<=', 2)->values()
            : $perencanaan;

        return view('erp.scm.index', [
            'pipeline' => $pipeline,
            'perencanaan' => $daftarPerencanaan,
            'kinerjaSupplier' => $kinerjaSupplier,
            'avgLeadTime' => $avgLeadTime,
            'filterStatus' => $filterStatus,
        ]);
    }
}
