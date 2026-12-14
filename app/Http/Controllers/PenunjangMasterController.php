<?php

namespace App\Http\Controllers;

use App\Models\PenunjangParameter;
use App\Models\Tindakan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Parameter hasil (satuan & nilai rujukan) untuk satu pemeriksaan laboratorium. */
class PenunjangMasterController extends Controller
{
    public function parameter(Tindakan $tindakan): View
    {
        abort_unless($tindakan->jenis_penunjang === 'lab', 404);

        return view('penunjang.parameter', ['tindakan' => $tindakan->load('parameters')]);
    }

    public function simpanParameter(Request $request, Tindakan $tindakan): RedirectResponse
    {
        abort_unless($tindakan->jenis_penunjang === 'lab', 404);
        $data = $request->validate([
            'loinc' => ['nullable', 'regex:/^\d{1,6}-\d$/'],
            'spesimen' => 'nullable|in:darah,urine',
            'parameter.*.loinc' => ['nullable', 'regex:/^\d{1,6}-\d$/'],
            'parameter' => 'array|max:60',
            'parameter.*.id' => 'nullable|integer',
            'parameter.*.nama' => 'required|string|max:100',
            'parameter.*.satuan' => 'nullable|string|max:30',
            'parameter.*.rujukan_min' => 'nullable|numeric',
            'parameter.*.rujukan_max' => 'nullable|numeric|gte:parameter.*.rujukan_min',
            'parameter.*.rujukan_teks' => 'nullable|string|max:100',
        ], ['parameter.*.rujukan_max.gte' => 'Batas atas rujukan harus ≥ batas bawah.'], ['parameter.*.nama' => 'nama parameter']);

        DB::transaction(function () use ($tindakan, $data): void {
            $tindakan->update(['loinc' => $data['loinc'] ?? null, 'spesimen' => $data['spesimen'] ?? null]);
            $simpan = [];
            foreach (array_values($data['parameter'] ?? []) as $i => $p) {
                $nilai = ['nama' => $p['nama'], 'satuan' => $p['satuan'] ?? null, 'rujukan_min' => $p['rujukan_min'] ?? null,
                    'rujukan_max' => $p['rujukan_max'] ?? null, 'rujukan_teks' => $p['rujukan_teks'] ?? null, 'urutan' => $i, 'loinc' => $p['loinc'] ?? null];
                $lama = ! empty($p['id']) ? $tindakan->parameters()->whereKey($p['id'])->first() : null;
                $simpan[] = $lama ? tap($lama)->update($nilai)->id : $tindakan->parameters()->create($nilai)->id;
            }
            PenunjangParameter::where('tindakan_id', $tindakan->id)->whereNotIn('id', $simpan)->delete();
        });

        return back()->with('success', 'Parameter '.$tindakan->nama.' disimpan.');
    }
}
