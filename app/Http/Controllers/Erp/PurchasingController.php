<?php

namespace App\Http\Controllers\Erp;

use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pembelian;
use App\Models\PermintaanBeli;
use App\Models\ReturPembelian;
use App\Models\ReturPembelianItem;
use App\Models\Supplier;
use App\Services\Erp\Akuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Modul Purchasing: Permintaan Beli (PR), Retur Pembelian ke Supplier, dan Manajemen Supplier. */
class PurchasingController extends ErpController
{
    // ------------------------------------------------------------------ Permintaan Pembelian (PR)

    public function prIndex(Request $request)
    {
        $prs = PermintaanBeli::with(['user', 'penyetuju', 'pembelian', 'items'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->q, fn ($q, $s) => $q->where('no_pr', 'like', "%$s%"))
            ->latest('tanggal')->latest('id')->paginate(20)->withQueryString();

        $ringkas = [
            'diajukan' => PermintaanBeli::where('status', 'diajukan')->count(),
            'disetujui' => PermintaanBeli::where('status', 'disetujui')->count(),
            'dipesan' => PermintaanBeli::where('status', 'dipesan')->count(),
        ];

        return view('erp.purchasing.pr-index', compact('prs', 'ringkas'));
    }

    public function prCreate(Request $request)
    {
        $saran = Obat::active()->menipis()->orderBy('nama')->get()
            ->map(fn (Obat $o): array => [
                'obat_id' => $o->id,
                'nama' => $o->nama,
                'satuan' => $o->satuan,
                'qty' => max(1, $o->stok_minimal * 2 - $o->stok),
                'estimasi_harga' => (float) $o->harga_beli,
                'catatan' => 'Stok menipis (sisa '.$o->stok.')',
            ]);

        return view('erp.purchasing.pr-form', [
            'obats' => Obat::active()->orderBy('nama')->get(['id', 'kode', 'nama', 'satuan', 'harga_beli', 'stok', 'stok_minimal']),
            'saran' => $request->boolean('saran') ? $saran : collect(),
            'jumlahSaran' => $saran->count(),
        ]);
    }

    public function prStore(Request $request)
    {
        $outletId = Outlet::aktif()->id;
        $data = $request->validate([
            'tanggal' => 'required|date',
            'dibutuhkan_tgl' => 'nullable|date|after_or_equal:tanggal',
            'prioritas' => 'required|in:normal,mendesak',
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.obat_id' => ['required', 'distinct', Rule::exists('obats', 'id')->where('outlet_id', $outletId)],
            'items.*.qty' => 'required|integer|min:1|max:100000',
            'items.*.estimasi_harga' => 'nullable|numeric|min:0',
            'items.*.catatan' => 'nullable|string|max:200',
        ], ['items.required' => 'Tambahkan minimal satu item.', 'items.*.obat_id.distinct' => 'Obat yang sama tercantum dua kali.']);

        $pr = DB::transaction(function () use ($data): PermintaanBeli {
            $outlet = Outlet::aktif();
            $awal = $outlet->awalan('PR').now()->format('ym');
            $seq = PermintaanBeli::where('no_pr', 'like', $awal.'%')->lockForUpdate()->count() + 1;
            $obats = Obat::whereIn('id', collect($data['items'])->pluck('obat_id'))->get()->keyBy('id');

            $pr = PermintaanBeli::create([
                'no_pr' => $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'tanggal' => $data['tanggal'],
                'dibutuhkan_tgl' => $data['dibutuhkan_tgl'] ?? null,
                'prioritas' => $data['prioritas'],
                'status' => 'diajukan',
                'catatan' => $data['catatan'] ?? null,
                'user_id' => auth()->id(),
            ]);

            foreach ($data['items'] as $row) {
                $obat = $obats[$row['obat_id']];
                $pr->items()->create([
                    'obat_id' => $obat->id,
                    'qty' => (int) $row['qty'],
                    'estimasi_harga' => isset($row['estimasi_harga']) && $row['estimasi_harga'] !== '' ? (float) $row['estimasi_harga'] : (float) $obat->harga_beli,
                    'catatan' => $row['catatan'] ?? null,
                ]);
            }

            return $pr;
        });

        return redirect()->route('erp.pr.show', $pr)->with('success', "Permintaan pembelian {$pr->no_pr} diajukan.");
    }

    public function prShow(PermintaanBeli $pr)
    {
        $pr->load(['items.obat', 'user', 'penyetuju', 'pembelian.supplier']);

        return view('erp.purchasing.pr-show', compact('pr'));
    }

    public function prSetujui(PermintaanBeli $pr)
    {
        abort_unless($pr->status === 'diajukan', 422, 'PR sudah diproses.');
        $pr->update([
            'status' => 'disetujui',
            'disetujui_oleh' => auth()->id(),
            'disetujui_at' => now(),
            'alasan_tolak' => null,
        ]);

        return back()->with('success', "PR {$pr->no_pr} disetujui dan siap dibuatkan PO.");
    }

    public function prTolak(Request $request, PermintaanBeli $pr)
    {
        abort_unless($pr->status === 'diajukan', 422, 'PR sudah diproses.');
        $data = $request->validate(['alasan_tolak' => 'required|string|max:255'], [], ['alasan_tolak' => 'alasan penolakan']);
        $pr->update([
            'status' => 'ditolak',
            'disetujui_oleh' => auth()->id(),
            'disetujui_at' => now(),
            'alasan_tolak' => $data['alasan_tolak'],
        ]);

        return back()->with('success', "PR {$pr->no_pr} ditolak.");
    }

    // ------------------------------------------------------------------ Retur Pembelian ke Supplier

    public function returIndex()
    {
        $returs = ReturPembelian::with(['pembelian', 'supplier', 'user'])->withCount('items')
            ->latest('tanggal')->latest('id')->paginate(20);
        $ringkas = [
            'jumlah' => ReturPembelian::count(),
            'total_bulan' => (float) ReturPembelian::whereBetween('tanggal', [today()->startOfMonth(), today()])->sum('total'),
            'total_semua' => (float) ReturPembelian::sum('total'),
        ];

        return view('erp.purchasing.retur-index', compact('returs', 'ringkas'));
    }

    public function returCreate(Request $request)
    {
        $pos = Pembelian::with(['supplier', 'items.obat'])->where('status', 'diterima')->latest('tanggal_terima')->limit(50)->get();
        $poTerpilih = $request->pembelian_id ? $pos->firstWhere('id', (int) $request->pembelian_id) : null;
        $sudahRetur = $poTerpilih
            ? ReturPembelianItem::query()
                ->join('retur_pembelians', 'retur_pembelians.id', '=', 'retur_pembelian_items.retur_pembelian_id')
                ->where('retur_pembelians.pembelian_id', $poTerpilih->id)
                ->groupBy('retur_pembelian_items.obat_id')
                ->selectRaw('retur_pembelian_items.obat_id, SUM(retur_pembelian_items.qty) as jml')
                ->pluck('jml', 'obat_id')
            : collect();

        return view('erp.purchasing.retur-form', compact('pos', 'poTerpilih', 'sudahRetur'));
    }

    public function returStore(Request $request)
    {
        $outletId = Outlet::aktif()->id;
        $data = $request->validate([
            'pembelian_id' => ['required', Rule::exists('pembelians', 'id')->where('outlet_id', $outletId)->where('status', 'diterima')],
            'tanggal' => 'required|date|before_or_equal:today',
            'alasan' => 'required|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.obat_id' => 'required|integer',
            'items.*.qty' => 'required|integer|min:0|max:100000',
        ], [], ['pembelian_id' => 'PO pembelian', 'alasan' => 'alasan retur']);

        $pilihan = collect($data['items'])->filter(fn (array $r): bool => (int) $r['qty'] > 0)->values();
        if ($pilihan->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Isi minimal satu item dengan jumlah retur lebih dari 0.']);
        }

        $retur = DB::transaction(function () use ($data, $pilihan): ReturPembelian {
            $po = Pembelian::whereKey($data['pembelian_id'])->lockForUpdate()->with(['items.obat', 'supplier'])->firstOrFail();
            $poItems = $po->items->keyBy('obat_id');
            $sudahRetur = ReturPembelianItem::query()
                ->join('retur_pembelians', 'retur_pembelians.id', '=', 'retur_pembelian_items.retur_pembelian_id')
                ->where('retur_pembelians.pembelian_id', $po->id)
                ->groupBy('retur_pembelian_items.obat_id')
                ->selectRaw('retur_pembelian_items.obat_id, SUM(retur_pembelian_items.qty) as jml')
                ->pluck('jml', 'obat_id');

            $outlet = Outlet::aktif();
            $awal = $outlet->awalan('RTB').now()->format('ym');
            $seq = ReturPembelian::where('no_retur', 'like', $awal.'%')->lockForUpdate()->count() + 1;
            $noRetur = $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            $subtotal = 0.0;
            $baris = [];
            foreach ($pilihan as $row) {
                $obatId = (int) $row['obat_id'];
                $qty = (int) $row['qty'];
                $poItem = $poItems[$obatId] ?? null;
                if (! $poItem) {
                    throw ValidationException::withMessages(['items' => 'Item retur tidak sesuai dengan PO yang dipilih.']);
                }
                $maks = (int) $poItem->qty - (int) ($sudahRetur[$obatId] ?? 0);
                if ($qty > $maks) {
                    throw ValidationException::withMessages(['items' => "Jumlah retur {$poItem->obat->nama} melebihi sisa yang dapat diretur ({$maks})."]);
                }
                if ($poItem->obat->stok < $qty) {
                    throw ValidationException::withMessages(['items' => "Stok {$poItem->obat->nama} tidak cukup untuk diretur (sisa {$poItem->obat->stok})."]);
                }
                // Nilai retur memakai harga netto (setelah diskon header PO), sama dengan nilai saat diterima
                $sub = round($qty * (float) $poItem->harga * $po->faktorNetto(), 2);
                $subtotal += $sub;
                $baris[] = ['poItem' => $poItem, 'qty' => $qty, 'sub' => $sub];
            }

            $ppn = round($subtotal * (float) $po->ppn_persen / 100, 2);
            $total = round($subtotal + $ppn, 2);

            $retur = ReturPembelian::create([
                'no_retur' => $noRetur,
                'pembelian_id' => $po->id,
                'supplier_id' => $po->supplier_id,
                'tanggal' => $data['tanggal'],
                'alasan' => $data['alasan'],
                'subtotal' => $subtotal,
                'ppn' => $ppn,
                'total' => $total,
                'user_id' => auth()->id(),
            ]);

            foreach ($baris as $b) {
                $poItem = $b['poItem'];
                $retur->items()->create([
                    'obat_id' => $poItem->obat_id,
                    'qty' => $b['qty'],
                    'harga' => round((float) $poItem->harga * $po->faktorNetto(), 2),
                    'subtotal' => $b['sub'],
                    'batch' => $poItem->batch,
                ]);
                // HPP rata-rata disesuaikan agar nilai stok tersisa sama dengan saldo akun persediaan
                $obat = Obat::whereKey($poItem->obat_id)->lockForUpdate()->first();
                $stokSisa = (int) $obat->stok - $b['qty'];
                if ($stokSisa > 0) {
                    $nilaiSisa = (int) $obat->stok * (float) $obat->harga_beli - $b['sub'];
                    $obat->update(['harga_beli' => round(max(0, $nilaiSisa) / $stokSisa, 2)]);
                }
                $poItem->obat->mutasi(-$b['qty'], 'retur_beli', "Retur pembelian ke {$po->supplier->nama}: {$data['alasan']}", $noRetur);
            }

            $po->increment('retur_total', $total);
            Akuntansi::returPembelian($retur->load(['supplier', 'pembelian']));

            return $retur;
        });

        return redirect()->route('erp.retur.index')->with('success', "Retur pembelian {$retur->no_retur} tercatat — stok & hutang supplier telah disesuaikan.");
    }

    // ------------------------------------------------------------------ Manajemen Supplier

    public function supplierIndex(Request $request)
    {
        $suppliers = Supplier::query()
            ->withCount(['pembelians as po_diterima_count' => fn ($q) => $q->where('status', 'diterima')])
            ->withSum(['pembelians as total_belanja' => fn ($q) => $q->where('status', 'diterima')], 'total')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('nama', 'like', "%$s%")->orWhere('kode', 'like', "%$s%")))
            ->orderByDesc('is_active')->orderBy('nama')->paginate(20)->withQueryString();

        return view('erp.purchasing.supplier-index', compact('suppliers'));
    }

    public function supplierStore(Request $request)
    {
        Supplier::create($this->validasiSupplier($request));

        return back()->with('success', 'Supplier ditambahkan.');
    }

    public function supplierUpdate(Request $request, Supplier $supplier)
    {
        $supplier->update($this->validasiSupplier($request, $supplier));

        return back()->with('success', 'Data supplier diperbarui.');
    }

    /** @return array<string, mixed> */
    private function validasiSupplier(Request $request, ?Supplier $supplier = null): array
    {
        return $request->validate([
            'kode' => ['required', 'alpha_dash', 'max:20', Rule::unique('suppliers', 'kode')->ignore($supplier)],
            'nama' => 'required|string|max:150',
            'kontak' => 'nullable|string|max:100',
            'telepon' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:100',
            'npwp' => 'nullable|string|max:30',
            'alamat' => 'nullable|string|max:255',
            'termin_hari' => 'required|integer|min:0|max:180',
            'lead_time_hari' => 'required|integer|min:1|max:90',
        ]) + ['is_active' => $request->boolean('is_active', true)];
    }
}
