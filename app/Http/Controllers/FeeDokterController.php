<?php

namespace App\Http\Controllers;

use App\Models\Dokter;
use App\Models\FeeDokterTindakan;
use App\Models\Tindakan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Fee jasa medis per tindakan untuk satu dokter. Tindakan tanpa fee khusus memakai "jasa medis tindakan (%)" default dokter.
 */
class FeeDokterController extends Controller
{
    public function index(Request $request, Dokter $dokter): View
    {
        $tindakans = Tindakan::active()
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('nama', 'like', "%$s%")->orWhere('kode', 'like', "%$s%")))
            ->orderBy('nama')->paginate(30)->withQueryString();

        return view('master.fee-dokter', [
            'dokter' => $dokter,
            'tindakans' => $tindakans,
            'fees' => $dokter->feeTindakans()->whereIn('tindakan_id', $tindakans->pluck('id'))->get()->keyBy('tindakan_id'),
            'jumlahFee' => $dokter->feeTindakans()->count(),
        ]);
    }

    /** Simpan fee untuk tindakan yang tampil; nilai kosong menghapus fee khusus (kembali ke persen default dokter). */
    public function simpan(Request $request, Dokter $dokter): RedirectResponse
    {
        $data = $request->validate([
            'fee' => 'array',
            'fee.*.jenis' => ['required', Rule::in(array_keys(FeeDokterTindakan::JENIS))],
            'fee.*.nilai' => 'nullable|numeric|min:0',
        ], [], ['fee.*.nilai' => 'nilai fee', 'fee.*.jenis' => 'jenis fee']);

        $rows = collect($data['fee'] ?? []);
        foreach ($rows as $tindakanId => $row) {
            if ($row['jenis'] === 'persen' && ($row['nilai'] ?? null) !== null && (float) $row['nilai'] > 100) {
                return back()->withInput()->withErrors(["fee.$tindakanId.nilai" => 'Fee persen maksimal 100%.']);
            }
        }
        $idSah = Tindakan::whereKey($rows->keys())->pluck('id')->all();

        DB::transaction(function () use ($rows, $idSah, $dokter): void {
            foreach ($rows as $tindakanId => $row) {
                if (! in_array((int) $tindakanId, $idSah, true)) {
                    continue;
                }
                $kunci = ['dokter_id' => $dokter->id, 'tindakan_id' => (int) $tindakanId];
                if (($row['nilai'] ?? null) === null || $row['nilai'] === '') {
                    FeeDokterTindakan::where($kunci)->delete();
                } else {
                    FeeDokterTindakan::updateOrCreate($kunci, ['jenis' => $row['jenis'], 'nilai' => $row['nilai']]);
                }
            }
        });

        return back()->with('success', 'Fee tindakan '.$dokter->nama.' disimpan.');
    }
}
