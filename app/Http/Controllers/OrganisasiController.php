<?php

namespace App\Http\Controllers;

use App\Models\Organisasi;
use Illuminate\Http\Request;

class OrganisasiController extends Controller
{
    public function edit()
    {
        $organisasi = Organisasi::utama()->load(['outlets' => fn ($q) => $q->withCount(['users'])]);

        return view('organisasi.edit', compact('organisasi'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:150',
            'nama_badan_hukum' => 'nullable|string|max:150',
            'npwp' => ['nullable', 'regex:/^[0-9.\-]{15,22}$/'],
            'alamat' => 'nullable|string|max:255',
            'telepon' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'penanggung_jawab' => 'nullable|string|max:100',
        ], ['npwp.regex' => 'Format NPWP 15/16 digit (boleh dengan titik/strip).'], ['nama' => 'nama organisasi', 'npwp' => 'NPWP']);

        Organisasi::utama()->update($data);

        return back()->with('success', 'Profil organisasi disimpan.');
    }
}
