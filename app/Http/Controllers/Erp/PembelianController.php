<?php

namespace App\Http\Controllers\Erp;

use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pembelian;
use App\Models\PermintaanBeli;
use App\Models\Supplier;
use App\Services\Erp\Akuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Pembelian obat/BHP: PO → penerimaan barang (stok + HPP rata-rata + hutang) → pembayaran hutang. */
class PembelianController extends ErpController
{
    public function index(Request $request)
    {
        $pembelians = Pembelian::with(['supplier', 'user'])->withCount('items')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('no_po', 'like', "%$s%")->orWhereHas('supplier', fn ($x) => $x->where('nama', 'like', "%$s%"))))
            ->latest('tanggal')->latest('id')->paginate(20)->withQueryString();
        $ringkas = [
            'dipesan' => Pembelian::where('status', 'dipesan')->sum('total'),
            'bulan_ini' => Pembelian::where('status', 'diterima')->whereBetween('tanggal_terima', [today()->startOfMonth(), today()])->sum('total'),
            'hutang' => (float) Pembelian::where('status', 'diterima')->sum(DB::raw('GREATEST(total - dibayar - retur_total, 0)')),
        ];

        return view('erp.pembelian.index', compact('pembelians', 'ringkas'));
    }

    public function create(Request $request)
    {
        $pr = $request->pr_id
            ? PermintaanBeli::with('items.obat')->where('status', 'disetujui')->find($request->pr_id)
            : null;
        // Saran item: obat dengan stok di bawah minimum
        $saran = Obat::active()->menipis()->orderBy('nama')->get()
            ->map(fn ($o) => ['obat_id' => $o->id, 'nama' => $o->nama, 'satuan' => $o->satuan, 'qty' => max(1, $o->stok_minimal * 2 - $o->stok), 'harga' => (float) $o->harga_beli]);

        $prefill = $pr
            ? $pr->items->map(fn ($i) => ['obat_id' => $i->obat_id, 'nama' => $i->obat->nama, 'satuan' => $i->obat->satuan, 'qty' => (int) $i->qty, 'harga' => (float) $i->estimasi_harga])
            : ($request->boolean('saran') ? $saran : collect());

        return view('erp.pembelian.form', [
            'suppliers' => Supplier::active()->orderBy('nama')->get(),
            'obats' => Obat::active()->orderBy('nama')->get(['id', 'kode', 'nama', 'satuan', 'harga_beli', 'stok']),
            'saran' => $prefill,
            'jumlahSaran' => $saran->count(),
            'pr' => $pr,
        ]);
    }

    public function store(Request $request)
    {
        $outletId = Outlet::aktif()->id;
        $data = $request->validate([
            'permintaan_beli_id' => ['nullable', Rule::exists('permintaan_belis', 'id')->where('outlet_id', $outletId)->where('status', 'disetujui')],
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'tanggal' => 'required|date',
            'diskon' => 'nullable|numeric|min:0',
            'ppn_persen' => 'required|numeric|in:0,11,12',
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.obat_id' => ['required', 'distinct', Rule::exists('obats', 'id')->where('outlet_id', $outletId)],
            'items.*.qty' => 'required|integer|min:1|max:100000',
            'items.*.harga' => 'required|numeric|min:0',
        ], ['items.required' => 'Tambahkan minimal satu item.', 'items.*.obat_id.distinct' => 'Obat yang sama tercantum dua kali.'], ['supplier_id' => 'supplier']);

        $po = DB::transaction(function () use ($data) {
            $outlet = Outlet::aktif();
            $awal = $outlet->awalan('PO').now()->format('ym');
            $seq = Pembelian::where('no_po', 'like', $awal.'%')->lockForUpdate()->count() + 1;
            $po = Pembelian::create([
                'no_po' => $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT), 'supplier_id' => $data['supplier_id'], 'tanggal' => $data['tanggal'],
                'status' => 'dipesan', 'diskon' => $data['diskon'] ?? 0, 'ppn_persen' => $data['ppn_persen'], 'catatan' => $data['catatan'] ?? null,
                'user_id' => auth()->id(), 'disetujui_oleh' => auth()->id(),
            ]);
            foreach ($data['items'] as $i) {
                $po->items()->create(['obat_id' => $i['obat_id'], 'qty' => $i['qty'], 'harga' => $i['harga'], 'subtotal' => $i['qty'] * $i['harga']]);
            }
            $po->load('items');
            $po->hitung();
            if ((float) $po->diskon > (float) $po->subtotal) {
                $po->diskon = $po->subtotal;
            }
            $po->hitung();
            $po->save();

            if (! empty($data['permintaan_beli_id'])) {
                PermintaanBeli::whereKey($data['permintaan_beli_id'])->where('status', 'disetujui')->update([
                    'status' => 'dipesan',
                    'pembelian_id' => $po->id,
                ]);
            }

            return $po;
        });

        return redirect()->route('erp.pembelian.show', $po)->with('success', "PO {$po->no_po} dibuat.");
    }

    public function show(Pembelian $pembelian)
    {
        $pembelian->load(['supplier', 'items.obat', 'pembayarans', 'returs.user', 'user', 'penerima']);

        return view('erp.pembelian.show', ['po' => $pembelian]);
    }

    public function cetak(Pembelian $pembelian)
    {
        $pembelian->load(['supplier', 'items.obat', 'user']);

        return view('erp.pembelian.cetak', ['po' => $pembelian, 'klinik' => Outlet::aktif()->identitas()]);
    }

    /** Terima barang: stok bertambah, harga beli rata-rata diperbarui, hutang & jurnal dibuat. */
    public function terima(Request $request, Pembelian $pembelian)
    {
        abort_unless($pembelian->status === 'dipesan', 422, 'PO sudah diproses.');
        $data = $request->validate([
            'no_faktur' => 'required|string|max:50',
            'tanggal_terima' => 'required|date|after_or_equal:'.$pembelian->tanggal->toDateString().'|before_or_equal:today',
            'items' => 'array',
            'items.*.batch' => 'nullable|string|max:30',
            'items.*.expired_at' => 'nullable|date|after:today',
        ], [], ['no_faktur' => 'nomor faktur', 'tanggal_terima' => 'tanggal terima']);

        DB::transaction(function () use ($pembelian, $data) {
            $po = Pembelian::whereKey($pembelian->id)->lockForUpdate()->first();
            abort_unless($po->status === 'dipesan', 422, 'PO sudah diproses.');
            $po->load(['items.obat', 'supplier']);
            $faktorNetto = $po->faktorNetto();
            foreach ($po->items as $item) {
                $in = $data['items'][$item->id] ?? [];
                $item->update(['batch' => $in['batch'] ?? null, 'expired_at' => $in['expired_at'] ?? null]);
                $item->obat->terimaPembelian($item->qty, round((float) $item->harga * $faktorNetto, 2), $po->no_po, $in['expired_at'] ?? null);
            }
            $po->update(['status' => 'diterima', 'no_faktur' => $data['no_faktur'], 'tanggal_terima' => $data['tanggal_terima'],
                'jatuh_tempo' => Carbon::parse($data['tanggal_terima'])->addDays($po->supplier->termin_hari), 'diterima_oleh' => auth()->id()]);
            Akuntansi::penerimaanBarang($po);
        });

        return back()->with('success', 'Barang diterima: stok bertambah, hutang usaha dan jurnal tercatat.');
    }

    public function batal(Pembelian $pembelian)
    {
        // Update bersyarat: PO yang sedang/baru diterima (stok & hutang sudah tercatat) tidak boleh tertimpa "batal"
        $dibatalkan = Pembelian::whereKey($pembelian->id)->where('status', 'dipesan')->update(['status' => 'batal']);
        abort_unless($dibatalkan === 1, 422, 'Hanya PO yang belum diterima yang dapat dibatalkan.');

        return back()->with('success', "PO {$pembelian->no_po} dibatalkan.");
    }

    public function bayar(Request $request, Pembelian $pembelian)
    {
        abort_unless($pembelian->status === 'diterima', 422, 'Barang belum diterima.');
        $data = $request->validate([
            'tanggal' => 'required|date|before_or_equal:today',
            'jumlah' => 'required|numeric|min:1|max:'.$pembelian->sisa(),
            'akun' => 'required|in:kas,bank',
            'keterangan' => 'nullable|string|max:200',
        ], ['jumlah.max' => 'Melebihi sisa hutang ('.rp($pembelian->sisa()).').']);

        DB::transaction(function () use ($pembelian, $data) {
            $po = Pembelian::whereKey($pembelian->id)->lockForUpdate()->first();
            abort_if((float) $data['jumlah'] > $po->sisa() + 0.009, 422, 'Melebihi sisa hutang.');
            $b = $po->pembayarans()->create($data + ['user_id' => auth()->id()]);
            $po->increment('dibayar', $data['jumlah']);
            Akuntansi::bayarHutang($b->load('pembelian.supplier'));
        });

        return back()->with('success', 'Pembayaran hutang dicatat.');
    }

    public function hutang(Request $request)
    {
        $pos = Pembelian::with('supplier')->where('status', 'diterima')->whereRaw('(total - dibayar - retur_total) > 0.009')
            ->when($request->supplier_id, fn ($q, $s) => $q->where('supplier_id', $s))
            ->orderBy('jatuh_tempo')->get();
        $perSupplier = $pos->groupBy('supplier_id')->map(fn ($g) => ['supplier' => $g->first()->supplier, 'jml' => $g->count(), 'sisa' => $g->sum(fn ($p) => $p->sisa()),
            'jatuh_tempo' => $g->filter(fn ($p) => $p->jatuh_tempo?->lte(today()))->sum(fn ($p) => $p->sisa())])->sortByDesc('sisa')->values();

        return view('erp.pembelian.hutang', ['pos' => $pos, 'perSupplier' => $perSupplier, 'suppliers' => Supplier::orderBy('nama')->get()]);
    }
}
