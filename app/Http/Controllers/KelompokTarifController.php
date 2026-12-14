<?php

namespace App\Http\Controllers;

use App\Models\KelompokTarif;
use App\Models\Obat;
use App\Models\Penjamin;
use App\Models\TarifKhusus;
use App\Models\Tindakan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Harga khusus per tindakan & obat untuk satu kelompok tarif.
 * Item tanpa harga khusus memakai tarif umum ± persen kelompok.
 */
class KelompokTarifController extends Controller
{
    /**
     * Pintasan dari master penjamin: buka daftar harga tindakan & obat penjamin ini.
     * Penjamin tanpa kelompok tarif dibuatkan kelompok sendiri (persen 0 = sama dengan tarif umum).
     */
    public function penjamin(Penjamin $penjamin): RedirectResponse
    {
        abort_if($penjamin->jenis === 'bpjs', 404);

        $kelompok = DB::transaction(function () use ($penjamin): KelompokTarif {
            $penjamin = Penjamin::lockForUpdate()->findOrFail($penjamin->id);
            if ($penjamin->kelompokTarif) {
                return $penjamin->kelompokTarif;
            }
            $kelompok = KelompokTarif::create([
                'kode' => 'PJ-'.$penjamin->id, 'nama' => 'Tarif '.$penjamin->nama,
                'persen_tindakan' => 0, 'persen_obat' => 0, 'persen_konsul' => 0,
                'keterangan' => 'Dibuat otomatis untuk penjamin '.$penjamin->nama, 'is_active' => true,
            ]);
            $penjamin->update(['kelompok_tarif_id' => $kelompok->id]);

            return $kelompok;
        });

        return redirect()->route('kelompok-tarif.harga', $kelompok);
    }

    public function harga(Request $request, KelompokTarif $kelompokTarif): View
    {
        $tipe = $request->input('tipe') === 'obat' ? 'obat' : 'tindakan';
        $model = $tipe === 'obat' ? Obat::class : Tindakan::class;

        $items = $model::active()
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('nama', 'like', "%$s%")->orWhere('kode', 'like', "%$s%")))
            ->orderBy('nama')->paginate(30)->withQueryString();

        $khusus = TarifKhusus::where('kelompok_tarif_id', $kelompokTarif->id)->where('item_type', $tipe)
            ->whereIn('item_id', $items->pluck('id'))->pluck('harga', 'item_id');

        return view('master.kelompok-tarif-harga', [
            'kelompok' => $kelompokTarif,
            'penjamins' => $kelompokTarif->penjamins()->orderBy('nama')->pluck('nama'),
            'tipe' => $tipe,
            'items' => $items,
            'khusus' => $khusus,
            'jumlahKhusus' => TarifKhusus::where('kelompok_tarif_id', $kelompokTarif->id)->selectRaw('item_type, COUNT(*) jml')->groupBy('item_type')->pluck('jml', 'item_type'),
        ]);
    }

    /** Simpan harga khusus untuk item yang tampil; isian kosong menghapus harga khusus (kembali ke persen kelompok). */
    public function simpanHarga(Request $request, KelompokTarif $kelompokTarif): RedirectResponse
    {
        $data = $request->validate([
            'tipe' => ['required', Rule::in(array_keys(TarifKhusus::TIPE))],
            'harga' => 'array',
            'harga.*' => 'nullable|numeric|min:0',
        ], [], ['harga.*' => 'harga khusus']);

        $model = TarifKhusus::TIPE[$data['tipe']];
        $idSah = $model::whereKey(array_keys($data['harga'] ?? []))->pluck('id')->all();

        DB::transaction(function () use ($data, $kelompokTarif, $idSah): void {
            foreach ($data['harga'] ?? [] as $itemId => $harga) {
                if (! in_array((int) $itemId, $idSah, true)) {
                    continue;
                }
                $kunci = ['kelompok_tarif_id' => $kelompokTarif->id, 'item_type' => $data['tipe'], 'item_id' => (int) $itemId];
                if ($harga === null || $harga === '') {
                    TarifKhusus::where($kunci)->delete();
                } else {
                    TarifKhusus::updateOrCreate($kunci, ['harga' => $harga]);
                }
            }
        });

        return back()->with('success', 'Harga khusus '.$kelompokTarif->nama.' disimpan.');
    }
}
