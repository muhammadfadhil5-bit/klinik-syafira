<?php

namespace App\Http\Controllers;

use App\Models\Obat;
use App\Models\Outlet;
use App\Models\PenjualanBebas;
use App\Services\Erp\Akuntansi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Kasir apotek (POS): penjualan obat bebas ke pembeli umum tanpa resep. */
class PosController extends Controller
{
    public function index(): View
    {
        $obats = Obat::active()->where('stok', '>', 0)->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'kategori', 'satuan', 'stok', 'harga_jual', 'expired_at']);
        $hariIni = PenjualanBebas::whereDate('tanggal', today())->where('status', 'lunas');

        return view('pos.index', [
            'obats' => $obats->map(fn (Obat $o): array => [
                'id' => $o->id, 'kode' => $o->kode, 'nama' => $o->nama, 'kategori' => $o->kategori, 'satuan' => $o->satuan,
                'stok' => (int) $o->stok, 'harga' => (float) $o->harga_jual, 'ed' => $o->expired_at?->format('d/m/Y'),
            ])->values(),
            'ringkasan' => ['jumlah' => (clone $hariIni)->count(), 'total' => (float) (clone $hariIni)->sum('total')],
            'terakhir' => PenjualanBebas::with('kasir')->latest('id')->limit(8)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.obat_id' => ['required', 'integer', 'distinct', Rule::exists('obats', 'id')->where('outlet_id', Outlet::aktif()->id)->where('is_active', true)],
            'items.*.qty' => 'required|integer|min:1|max:10000',
            'diskon' => 'nullable|numeric|min:0',
            'metode' => ['required', Rule::in(array_keys(PenjualanBebas::METODE))],
            'dibayar' => 'nullable|numeric|min:0',
            'pembeli_nama' => 'nullable|string|max:100',
            'pembeli_telepon' => 'nullable|string|max:30',
        ], ['items.required' => 'Keranjang masih kosong.', 'items.*.obat_id.distinct' => 'Obat yang sama tercatat dua kali di keranjang.'], ['metode' => 'metode bayar']);

        $penjualan = DB::transaction(function () use ($data): PenjualanBebas {
            $outlet = Outlet::aktif();
            $obats = Obat::whereIn('id', collect($data['items'])->pluck('obat_id'))->lockForUpdate()->get()->keyBy('id');

            $subtotal = 0.0;
            foreach ($data['items'] as $row) {
                $obat = $obats[$row['obat_id']];
                if ((float) $obat->harga_jual <= 0) {
                    throw ValidationException::withMessages(['items' => "Harga jual {$obat->nama} belum diisi di data obat."]);
                }
                if ($obat->stok < (int) $row['qty']) {
                    throw ValidationException::withMessages(['items' => "Stok {$obat->nama} tidak cukup (sisa {$obat->stok} {$obat->satuan})."]);
                }
                $subtotal += round((int) $row['qty'] * (float) $obat->harga_jual, 2);
            }

            $diskon = round((float) ($data['diskon'] ?? 0), 2);
            if ($diskon > $subtotal) {
                throw ValidationException::withMessages(['diskon' => 'Diskon melebihi total belanja.']);
            }
            $total = round($subtotal - $diskon, 2);
            $dibayar = $data['metode'] === 'tunai' ? round((float) ($data['dibayar'] ?? 0), 2) : $total;
            if ($dibayar < $total) {
                throw ValidationException::withMessages(['dibayar' => 'Uang diterima kurang dari total belanja.']);
            }

            $awal = $outlet->awalan('POS').now()->format('ymd');
            $seq = (int) PenjualanBebas::semuaOutlet()->where('no_nota', 'like', $awal.'%')->lockForUpdate()
                ->max(DB::raw('CAST(SUBSTRING(no_nota, '.(strlen($awal) + 1).') AS UNSIGNED)')) + 1;

            $penjualan = PenjualanBebas::create([
                'no_nota' => $awal.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'tanggal' => now(),
                'pembeli_nama' => $data['pembeli_nama'] ?? null,
                'pembeli_telepon' => $data['pembeli_telepon'] ?? null,
                'subtotal' => $subtotal,
                'diskon' => $diskon,
                'total' => $total,
                'metode' => $data['metode'],
                'dibayar' => $dibayar,
                'kembalian' => round($dibayar - $total, 2),
                'status' => 'lunas',
                'user_id' => auth()->id(),
            ]);

            foreach ($data['items'] as $row) {
                $obat = $obats[$row['obat_id']];
                $qty = (int) $row['qty'];
                $penjualan->items()->create([
                    'obat_id' => $obat->id,
                    'kode_obat' => $obat->kode,
                    'nama_obat' => $obat->nama,
                    'satuan' => $obat->satuan,
                    'qty' => $qty,
                    'harga' => $obat->harga_jual,
                    'hpp' => $obat->harga_beli,
                    'subtotal' => round($qty * (float) $obat->harga_jual, 2),
                ]);
                $obat->mutasi(-$qty, 'jual', 'Penjualan bebas', $penjualan->no_nota);
            }

            Akuntansi::penjualanBebas($penjualan);

            return $penjualan;
        });

        return redirect()->route('pos.struk', $penjualan)->with('success', "Penjualan {$penjualan->no_nota} tersimpan.");
    }

    public function struk(PenjualanBebas $penjualan): View
    {
        return view('pos.struk', ['p' => $penjualan->load(['items', 'kasir']), 'outlet' => Outlet::aktif()]);
    }

    public function riwayat(Request $request): View
    {
        $tanggal = $request->date('tanggal') ?? today();
        $query = PenjualanBebas::with('kasir')->withCount('items')->whereDate('tanggal', $tanggal);
        $lunas = (clone $query)->where('status', 'lunas')->with('items')->get();

        return view('pos.riwayat', [
            'tanggal' => $tanggal,
            'penjualans' => $query->latest('id')->paginate(30)->withQueryString(),
            'ringkasan' => [
                'jumlah' => $lunas->count(),
                'omzet' => (float) $lunas->sum('total'),
                'diskon' => (float) $lunas->sum('diskon'),
                'laba_kotor' => (float) $lunas->sum('total') - $lunas->sum(fn (PenjualanBebas $p): float => $p->totalHpp()),
                'per_metode' => $lunas->groupBy('metode')->map(fn ($g) => (float) $g->sum('total')),
            ],
        ]);
    }

    public function batal(Request $request, PenjualanBebas $penjualan): RedirectResponse
    {
        $data = $request->validate(['alasan' => 'required|string|max:200'], [], ['alasan' => 'alasan pembatalan']);

        DB::transaction(function () use ($penjualan, $data): void {
            $p = PenjualanBebas::whereKey($penjualan->id)->lockForUpdate()->with('items.obat')->firstOrFail();
            if (! $p->bolehDibatalkan()) {
                throw ValidationException::withMessages(['alasan' => 'Hanya penjualan hari ini yang belum dibatalkan yang dapat dibatalkan.']);
            }
            foreach ($p->items as $item) {
                $item->obat->mutasi($item->qty, 'jual', "Batal penjualan {$p->no_nota}", $p->no_nota);
            }
            $p->update(['status' => 'batal', 'dibatalkan_oleh' => auth()->id(), 'alasan_batal' => $data['alasan'], 'dibatalkan_at' => now()]);
            Akuntansi::batalPenjualanBebas($p);
        });

        return back()->with('success', "Penjualan {$penjualan->no_nota} dibatalkan dan stok dikembalikan.");
    }
}
