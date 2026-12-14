<?php

namespace App\Http\Controllers\Erp;

use App\Models\Aset;
use App\Models\AsetPenyusutan;
use App\Services\Erp\Akuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AsetController extends ErpController
{
    public function index(Request $request)
    {
        $asets = Aset::with('penyusutans')
            ->when($request->kategori, fn ($q, $k) => $q->where('kategori', $k))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('nama', 'like', "%$s%")->orWhere('kode', 'like', "%$s%")))
            ->orderBy('kode')->get();
        $periodeTerakhir = AsetPenyusutan::whereIn('aset_id', Aset::pluck('id'))->max('periode');

        return view('erp.aset.index', compact('asets', 'periodeTerakhir'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($data) {
            $a = Aset::create($data);
            Akuntansi::perolehanAset($a);
        });

        return back()->with('success', 'Aset dicatat dan dijurnal.');
    }

    public function update(Request $request, Aset $aset)
    {
        // Nilai perolehan terkunci setelah dijurnal; hanya data administratif yang dapat diubah
        $aset->update($request->validate([
            'nama' => 'required|string|max:150',
            'lokasi' => 'nullable|string|max:100',
            'kondisi' => 'required|in:'.implode(',', array_keys(Aset::KONDISI)),
        ]) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Aset diperbarui.');
    }

    public function susutkan(Request $request)
    {
        $data = $request->validate(['periode' => 'required|date_format:Y-m|before_or_equal:'.today()->format('Y-m')]);
        $h = Akuntansi::susutkan($data['periode']);

        return back()->with('success', $h['jumlah'] ? "Penyusutan {$data['periode']}: {$h['jumlah']} aset, total ".rp($h['nilai']).'.' : "Tidak ada penyusutan baru untuk {$data['periode']}.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('asets', 'kode')],
            'nama' => 'required|string|max:150',
            'kategori' => 'required|in:'.implode(',', array_keys(Aset::KATEGORI)),
            'tgl_perolehan' => 'required|date|before_or_equal:today',
            'harga_perolehan' => 'required|numeric|min:1',
            'nilai_residu' => 'nullable|numeric|min:0|lt:harga_perolehan',
            'umur_bulan' => 'required|integer|min:1|max:600',
            'lokasi' => 'nullable|string|max:100',
            'kondisi' => 'required|in:'.implode(',', array_keys(Aset::KONDISI)),
            'sumber_dana' => 'required|in:'.implode(',', array_keys(Aset::SUMBER)),
        ], [], ['umur_bulan' => 'umur manfaat']) + ['is_active' => true];
    }
}
