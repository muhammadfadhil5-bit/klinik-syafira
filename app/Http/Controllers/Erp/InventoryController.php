<?php

namespace App\Http\Controllers\Erp;

use App\Models\Obat;
use App\Models\ObatMutasi;
use App\Models\Outlet;
use App\Models\PembelianItem;
use App\Models\StokOpname;
use App\Models\TransferStok;
use App\Services\Erp\Akuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Modul Inventory & Gudang: ringkasan stok & batch, stok opname massal, dan transfer stok antar-outlet. */
class InventoryController extends ErpController
{
    public function index(Request $request)
    {
        $obats = Obat::query()
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('nama', 'like', "%$s%")->orWhere('kode', 'like', "%$s%")))
            ->when($request->kategori, fn ($q, $k) => $q->where('kategori', $k))
            ->when($request->filter === 'habis', fn ($q) => $q->where('stok', '<=', 0))
            ->when($request->filter === 'menipis', fn ($q) => $q->menipis())
            ->when($request->filter === 'expired', fn ($q) => $q->where('stok', '>', 0)->whereNotNull('expired_at')->whereDate('expired_at', '<=', today()->addMonths(3)))
            ->orderBy('nama')->paginate(25)->withQueryString();

        $batchTerbaru = PembelianItem::query()
            ->whereIn('obat_id', $obats->pluck('id'))
            ->whereNotNull('batch')
            ->orderByDesc('id')
            ->get()
            ->unique('obat_id')
            ->keyBy('obat_id');

        $ringkas = [
            'sku' => Obat::active()->count(),
            'nilai' => (float) Obat::sum(DB::raw('stok * harga_beli')),
            'habis' => Obat::active()->where('stok', '<=', 0)->count(),
            'menipis' => Obat::active()->menipis()->count(),
            'expired' => Obat::active()->where('stok', '>', 0)->whereNotNull('expired_at')->whereDate('expired_at', '<=', today()->addMonths(3))->count(),
            'transfer_aktif' => TransferStok::where('status', 'dikirim')
                ->where(fn ($q) => $q->where('outlet_asal_id', Outlet::aktif()->id)->orWhere('outlet_tujuan_id', Outlet::aktif()->id))
                ->count(),
        ];

        $mutasiTerakhir = ObatMutasi::with(['obat', 'user'])
            ->whereHas('obat')
            ->latest('id')->limit(10)->get();

        return view('erp.inventory.index', [
            'obats' => $obats,
            'batchTerbaru' => $batchTerbaru,
            'ringkas' => $ringkas,
            'kategoris' => Obat::whereNotNull('kategori')->distinct()->orderBy('kategori')->pluck('kategori'),
            'mutasiTerakhir' => $mutasiTerakhir,
        ]);
    }

    // ------------------------------------------------------------------ Stok Opname

    public function opnameIndex()
    {
        $opnames = StokOpname::with('user')->latest('tanggal')->latest('id')->paginate(20);

        return view('erp.inventory.opname-index', compact('opnames'));
    }

    public function opnameCreate()
    {
        $obats = Obat::active()->orderBy('nama')->get(['id', 'kode', 'nama', 'kategori', 'satuan', 'stok', 'harga_beli']);

        return view('erp.inventory.opname-form', compact('obats'));
    }

    public function opnameStore(Request $request)
    {
        $outletId = Outlet::aktif()->id;
        $data = $request->validate([
            'tanggal' => 'required|date|before_or_equal:today',
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.obat_id' => ['required', 'distinct', Rule::exists('obats', 'id')->where('outlet_id', $outletId)],
            'items.*.stok_fisik' => 'required|integer|min:0|max:1000000',
            'items.*.keterangan' => 'nullable|string|max:200',
        ]);

        $opname = DB::transaction(function () use ($data): StokOpname {
            $outlet = Outlet::aktif();
            $awal = $outlet->awalan('SO').now()->format('ym');
            $seq = StokOpname::where('no_opname', 'like', $awal.'%')->lockForUpdate()->count() + 1;
            $noOpname = $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            $obats = Obat::whereIn('id', collect($data['items'])->pluck('obat_id'))->lockForUpdate()->get()->keyBy('id');
            $opname = StokOpname::create([
                'no_opname' => $noOpname,
                'tanggal' => $data['tanggal'],
                'catatan' => $data['catatan'] ?? null,
                'total_item' => count($data['items']),
                'item_selisih' => 0,
                'nilai_selisih' => 0,
                'user_id' => auth()->id(),
            ]);

            $jmlSelisih = 0;
            $nilaiSelisih = 0.0;

            foreach ($data['items'] as $row) {
                $obat = $obats[$row['obat_id']];
                $sistem = (int) $obat->stok;
                $fisik = (int) $row['stok_fisik'];
                $selisih = $fisik - $sistem;
                $harga = (float) $obat->harga_beli;
                $nilai = round($selisih * $harga, 2);

                $opname->items()->create([
                    'obat_id' => $obat->id,
                    'stok_sistem' => $sistem,
                    'stok_fisik' => $fisik,
                    'selisih' => $selisih,
                    'harga_beli' => $harga,
                    'nilai_selisih' => $nilai,
                    'keterangan' => $row['keterangan'] ?? null,
                ]);

                if ($selisih !== 0) {
                    $jmlSelisih++;
                    $nilaiSelisih += $nilai;
                    $ket = 'Stok opname '.$noOpname.(! empty($row['keterangan']) ? ' — '.$row['keterangan'] : '');
                    $obat->mutasi($selisih, 'koreksi', $ket, $noOpname);
                }
            }

            $opname->update([
                'item_selisih' => $jmlSelisih,
                'nilai_selisih' => round($nilaiSelisih, 2),
            ]);

            return $opname;
        });

        return redirect()->route('erp.inventory.opname.show', $opname)->with('success', "Stok opname {$opname->no_opname} tersimpan ({$opname->item_selisih} item disesuaikan).");
    }

    public function opnameShow(StokOpname $opname)
    {
        $opname->load(['items.obat', 'user']);

        return view('erp.inventory.opname-show', compact('opname'));
    }

    // ------------------------------------------------------------------ Transfer Stok Antar-Outlet

    public function transferIndex(Request $request)
    {
        $aktif = Outlet::aktif();
        $semua = $request->query('outlet') === 'semua' && $request->user()->bisaKonsolidasi();
        $transfers = TransferStok::with(['outletAsal', 'outletTujuan', 'pengirim', 'penerima'])->withCount('items')
            ->when(! $semua, fn ($q) => $q->where(fn ($w) => $w->where('outlet_asal_id', $aktif->id)->orWhere('outlet_tujuan_id', $aktif->id)))
            ->when($semua, function ($q) use ($request) {
                $ids = $request->user()->outletDiizinkan()->pluck('id');
                $q->where(fn ($w) => $w->whereIn('outlet_asal_id', $ids)->orWhereIn('outlet_tujuan_id', $ids));
            })
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest('tanggal')->latest('id')->paginate(20)->withQueryString();

        return view('erp.inventory.transfer-index', [
            'transfers' => $transfers,
            'outletAktif' => $aktif,
            'jumlahOutlet' => Outlet::active()->count(),
        ]);
    }

    public function transferCreate()
    {
        $aktif = Outlet::aktif();
        $tujuans = Outlet::active()->where('id', '!=', $aktif->id)->orderBy('kode')->get();
        $obats = Obat::active()->where('stok', '>', 0)->orderBy('nama')->get(['id', 'kode', 'nama', 'satuan', 'stok', 'harga_beli', 'expired_at']);

        return view('erp.inventory.transfer-form', [
            'outletAktif' => $aktif,
            'tujuans' => $tujuans,
            'obats' => $obats,
        ]);
    }

    public function transferStore(Request $request)
    {
        $asal = Outlet::aktif();
        $data = $request->validate([
            'outlet_tujuan_id' => ['required', 'integer', Rule::exists('outlets', 'id')->where('is_active', true)->whereNot('id', $asal->id)],
            'tanggal' => 'required|date|before_or_equal:today',
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.obat_id' => ['required', 'distinct', Rule::exists('obats', 'id')->where('outlet_id', $asal->id)],
            'items.*.qty' => 'required|integer|min:1|max:100000',
        ], ['items.required' => 'Tambahkan minimal satu item obat.', 'items.*.obat_id.distinct' => 'Obat yang sama tidak boleh dipilih dua kali.'], ['outlet_tujuan_id' => 'outlet tujuan']);

        $transfer = DB::transaction(function () use ($data, $asal): TransferStok {
            $tujuan = Outlet::findOrFail($data['outlet_tujuan_id']);
            $awal = $asal->awalan('TRF').now()->format('ym');
            $seq = TransferStok::where('no_transfer', 'like', $awal.'%')->lockForUpdate()->count() + 1;
            $noTransfer = $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            $obats = Obat::whereIn('id', collect($data['items'])->pluck('obat_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($data['items'] as $row) {
                $obat = $obats[$row['obat_id']];
                if ($obat->stok < (int) $row['qty']) {
                    throw ValidationException::withMessages(['items' => "Stok {$obat->nama} tidak cukup (sisa {$obat->stok})."]);
                }
            }

            $transfer = TransferStok::create([
                'no_transfer' => $noTransfer,
                'outlet_asal_id' => $asal->id,
                'outlet_tujuan_id' => $tujuan->id,
                'tanggal' => $data['tanggal'],
                'status' => 'dikirim',
                'catatan' => $data['catatan'] ?? null,
                'dikirim_oleh' => auth()->id(),
            ]);

            $totalNilai = 0.0;
            foreach ($data['items'] as $row) {
                $obat = $obats[$row['obat_id']];
                $qty = (int) $row['qty'];
                $harga = (float) $obat->harga_beli;
                $subtotal = round($qty * $harga, 2);
                $totalNilai += $subtotal;

                $transfer->items()->create([
                    'obat_asal_id' => $obat->id,
                    'kode_obat' => $obat->kode,
                    'nama_obat' => $obat->nama,
                    'satuan' => $obat->satuan,
                    'qty' => $qty,
                    'harga_beli' => $harga,
                    'subtotal' => $subtotal,
                    'expired_at' => $obat->expired_at,
                ]);

                $obat->mutasi(-$qty, 'transfer', "Transfer keluar ke Outlet {$tujuan->kode}", $noTransfer);
            }

            Akuntansi::transferKeluar($transfer->load(['outletAsal', 'outletTujuan']), round($totalNilai, 2));

            return $transfer;
        });

        return redirect()->route('erp.inventory.transfer.show', $transfer)->with('success', "Transfer {$transfer->no_transfer} dikirim ke Outlet {$transfer->outletTujuan->kode}.");
    }

    public function transferShow(TransferStok $transfer)
    {
        $aktif = Outlet::aktif();
        $user = auth()->user();
        $outletDiizinkan = $user->outletDiizinkan()->pluck('id');
        $bolehLihat = ($user->bisaKonsolidasi() && ($outletDiizinkan->contains($transfer->outlet_asal_id) || $outletDiizinkan->contains($transfer->outlet_tujuan_id)))
            || $transfer->outlet_asal_id === $aktif->id
            || $transfer->outlet_tujuan_id === $aktif->id;
        abort_unless($bolehLihat, 403, 'Transfer ini milik outlet lain.');

        $transfer->load(['outletAsal', 'outletTujuan', 'items', 'pengirim', 'penerima']);

        return view('erp.inventory.transfer-show', [
            'transfer' => $transfer,
            'outletAktif' => $aktif,
        ]);
    }

    public function transferTerima(TransferStok $transfer)
    {
        $aktif = Outlet::aktif();
        abort_unless($transfer->status === 'dikirim', 422, 'Transfer sudah diproses.');
        abort_unless($transfer->outlet_tujuan_id === $aktif->id || auth()->user()->role === 'admin', 403, 'Penerimaan dilakukan dari outlet tujuan.');

        DB::transaction(function () use ($transfer, $aktif): void {
            $t = TransferStok::whereKey($transfer->id)->lockForUpdate()->with(['outletAsal', 'outletTujuan', 'items.obatAsal'])->firstOrFail();
            abort_unless($t->status === 'dikirim', 422, 'Transfer sudah diproses.');

            $tujuan = $t->outletTujuan;
            Outlet::pakai($tujuan);
            try {
                $totalNilai = 0.0;
                foreach ($t->items as $item) {
                    $obatTujuan = Obat::where('kode', $item->kode_obat)->first();
                    if (! $obatTujuan) {
                        $sumber = $item->obatAsal;
                        $obatTujuan = Obat::create([
                            'outlet_id' => $tujuan->id,
                            'kode' => $item->kode_obat,
                            'nama' => $item->nama_obat,
                            'kategori' => $sumber?->kategori,
                            'kfa_kode' => $sumber?->kfa_kode,
                            'satuan' => $item->satuan,
                            'harga_beli' => $item->harga_beli,
                            'harga_jual' => $sumber?->harga_jual ?? $item->harga_beli,
                            'stok' => 0,
                            'stok_minimal' => $sumber?->stok_minimal ?? 10,
                            'expired_at' => $item->expired_at,
                            'is_active' => true,
                        ]);
                    }

                    $obatTujuan->terimaTransfer(
                        $item->qty,
                        (float) $item->harga_beli,
                        $t->no_transfer,
                        "Transfer masuk dari Outlet {$t->outletAsal->kode}",
                        $item->expired_at?->toDateString()
                    );
                    $item->update(['obat_tujuan_id' => $obatTujuan->id]);
                    $totalNilai += (float) $item->subtotal;
                }

                $t->update([
                    'status' => 'diterima',
                    'diterima_oleh' => auth()->id(),
                    'diterima_at' => now(),
                ]);

                Akuntansi::transferMasuk($t, round($totalNilai, 2));
            } finally {
                Outlet::pakai($aktif);
            }
        });

        return back()->with('success', "Transfer {$transfer->no_transfer} diterima. Stok outlet tujuan telah diperbarui.");
    }

    public function transferBatal(TransferStok $transfer)
    {
        $aktif = Outlet::aktif();
        abort_unless($transfer->status === 'dikirim', 422, 'Hanya transfer dalam pengiriman yang dapat dibatalkan.');
        abort_unless($transfer->outlet_asal_id === $aktif->id || auth()->user()->role === 'admin', 403, 'Pembatalan dilakukan dari outlet asal.');

        DB::transaction(function () use ($transfer, $aktif): void {
            $t = TransferStok::whereKey($transfer->id)->lockForUpdate()->with(['outletAsal', 'outletTujuan', 'items.obatAsal'])->firstOrFail();
            abort_unless($t->status === 'dikirim', 422, 'Transfer sudah diproses.');

            Outlet::pakai($t->outletAsal);
            try {
                $totalNilai = 0.0;
                foreach ($t->items as $item) {
                    $item->obatAsal?->mutasi($item->qty, 'transfer', "Batal transfer {$t->no_transfer}", $t->no_transfer);
                    $totalNilai += (float) $item->subtotal;
                }
                $t->update(['status' => 'batal']);
                Akuntansi::batalTransfer($t, round($totalNilai, 2));
            } finally {
                Outlet::pakai($aktif);
            }
        });

        return back()->with('success', "Transfer {$transfer->no_transfer} dibatalkan dan stok dikembalikan.");
    }
}
