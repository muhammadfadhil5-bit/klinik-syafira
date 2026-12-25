<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pengaturan bentuk kwitansi kasir untuk outlet yang sedang dibuka. */
class KwitansiController extends Controller
{
    public function edit(Request $request): View
    {
        $outlet = Outlet::aktif();
        abort_unless($request->user()->bisaAturKwitansi($outlet), 403);

        return view('outlet.kwitansi', ['outlet' => $outlet, 'isi' => $outlet->kwitansi(), 'klinik' => $outlet->identitas()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $outlet = Outlet::aktif();
        abort_unless($request->user()->bisaAturKwitansi($outlet), 403);

        $data = $request->validate([
            'kertas' => 'required|in:A4,A5',
            'judul' => 'nullable|string|max:30',
            'logo' => 'boolean',
            'kop' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:255',
            'penanda' => 'nullable|string|max:40',
        ], [], ['kertas' => 'ukuran kertas', 'kop' => 'keterangan kop', 'penanda' => 'penanda tangan']);

        $outlet->pengaturan = array_merge($outlet->pengaturan ?? [], [
            'kwitansi_kertas' => $data['kertas'],
            'kwitansi_judul' => $data['judul'] ?? null,
            'kwitansi_logo' => $request->boolean('logo'),
            'kwitansi_kop' => $data['kop'] ?? null,
            'catatan_invoice' => $data['catatan'] ?? null,
            'kwitansi_penanda' => $data['penanda'] ?? null,
        ]);
        $outlet->save();

        return redirect()->route('kwitansi.edit')->with('success', 'Pengaturan kwitansi disimpan.');
    }
}
