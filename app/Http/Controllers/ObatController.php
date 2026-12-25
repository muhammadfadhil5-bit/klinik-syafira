<?php

namespace App\Http\Controllers;

use App\Models\Obat;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ObatController extends Controller
{
    public function index(Request $request)
    {
        $obats = Obat::query()
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('nama', 'like', "%$s%")->orWhere('kode', 'like', "%$s%")))
            ->when($request->kategori, fn ($q, $k) => $q->where('kategori', $k))
            ->when($request->filter === 'menipis', fn ($q) => $q->menipis())
            ->when($request->filter === 'expired', fn ($q) => $q->whereDate('expired_at', '<=', today()->addMonths(3)))
            ->orderBy('nama')->paginate(20)->withQueryString();

        return view('obat.index', [
            'obats' => $obats,
            'kategoris' => Obat::whereNotNull('kategori')->distinct()->orderBy('kategori')->pluck('kategori'),
            'nilaiStok' => (float) Obat::sum(DB::raw('stok * harga_beli')),
        ]);
    }

    public function create()
    {
        return view('obat.form', ['obat' => new Obat(['satuan' => 'Tablet', 'stok_minimal' => 10, 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $stokAwal = (int) ($request->validate(['stok_awal' => 'nullable|integer|min:0'])['stok_awal'] ?? 0);

        DB::transaction(function () use ($data, $stokAwal) {
            $obat = Obat::create($data + ['stok' => 0]);
            if ($stokAwal > 0) {
                $obat->mutasi($stokAwal, 'masuk', 'Stok awal');
            }
        });

        return redirect()->route('obat.index')->with('success', 'Obat ditambahkan.');
    }

    public function edit(Obat $obat)
    {
        return view('obat.form', compact('obat'));
    }

    public function update(Request $request, Obat $obat)
    {
        $obat->update($this->validated($request, $obat));

        return redirect()->route('obat.index')->with('success', 'Data obat diperbarui.');
    }

    public function kartuStok(Obat $obat)
    {
        $mutasis = $obat->mutasis()->with('user')->latest('id')->paginate(25);

        return view('obat.kartu-stok', compact('obat', 'mutasis'));
    }

    public function mutasi(Request $request, Obat $obat)
    {
        $data = $request->validate([
            'jenis' => 'required|in:masuk,keluar,koreksi',
            'qty' => 'required|integer|min:0',
            'keterangan' => 'required|string|max:255',
        ]);

        $qty = match ($data['jenis']) {
            'masuk' => $data['qty'],
            'keluar' => -$data['qty'],
            'koreksi' => $data['qty'] - Obat::whereKey($obat->id)->value('stok'), // qty = stok fisik; dihitung ulang di bawah dalam kunci
        };

        if ($qty === 0) {
            return back()->with('error', 'Tidak ada perubahan stok.');
        }

        try {
            if ($data['jenis'] === 'koreksi') {
                DB::transaction(function () use ($obat, $data): void {
                    $stokTerkunci = (int) Obat::whereKey($obat->id)->lockForUpdate()->value('stok');
                    if ((int) $data['qty'] !== $stokTerkunci) {
                        $obat->mutasi((int) $data['qty'] - $stokTerkunci, 'koreksi', $data['keterangan']);
                    }
                });
            } else {
                $obat->mutasi($qty, $data['jenis'], $data['keterangan']);
            }
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Stok diperbarui. Stok sekarang: '.$obat->stok.' '.$obat->satuan.'.');
    }

    private function validated(Request $request, ?Obat $obat = null): array
    {
        return $request->validate([
            'kode' => ['required', 'string', 'max:20', Rule::unique('obats', 'kode')->where('outlet_id', Outlet::aktif()->id)->ignore($obat)],
            'nama' => 'required|string|max:150',
            'kategori' => 'nullable|string|max:50',
            'kandungan' => 'nullable|string|max:150',
            'dosis' => 'nullable|string|max:50',
            'bentuk' => 'nullable|string|max:30',
            'kfa_kode' => ['nullable', 'regex:/^9\d{7}$/'],
            'satuan' => 'required|string|max:20',
            'harga_beli' => 'required|numeric|min:0',
            'harga_jual' => 'required|numeric|min:0',
            'stok_minimal' => 'required|integer|min:0',
            'expired_at' => 'nullable|date',
            'is_active' => 'boolean',
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
