<?php

namespace App\Http\Controllers;

use App\Models\Organisasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024|dimensions:max_width=2000,max_height=2000',
            'hapus_logo' => 'boolean',
        ], ['npwp.regex' => 'Format NPWP 15/16 digit (boleh dengan titik/strip).'], ['nama' => 'nama organisasi', 'npwp' => 'NPWP']);

        $organisasi = Organisasi::utama();
        $organisasi->fill(collect($data)->except(['logo', 'hapus_logo'])->all());
        $this->simpanLogo($request, $organisasi);
        $organisasi->save();

        return back()->with('success', 'Profil organisasi disimpan.');
    }

    /** Tampilkan logo organisasi. Publik agar bisa dipakai di halaman login. */
    public function logo(): StreamedResponse
    {
        $organisasi = Organisasi::utama();
        abort_unless($organisasi->punyaLogo(), 404);

        return Storage::disk('local')->response($organisasi->logo_path, null, ['Cache-Control' => 'public, max-age=604800']);
    }

    /** Ganti atau hapus logo organisasi (disimpan bersama profil). File lama dihapus agar tidak menumpuk. */
    private function simpanLogo(Request $request, Organisasi $organisasi): void
    {
        $lama = $organisasi->logo_path;
        if ($request->hasFile('logo')) {
            $organisasi->logo_path = $request->file('logo')->store('logo-organisasi', 'local');
        } elseif ($request->boolean('hapus_logo')) {
            $organisasi->logo_path = null;
        } else {
            return;
        }
        if ($lama && $lama !== $organisasi->logo_path) {
            Storage::disk('local')->delete($lama);
        }
    }
}
