<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\Rujukan;
use Illuminate\Http\Request;

class RujukanController extends Controller
{
    public function index(Request $request)
    {
        $dari = $request->date('dari') ?? today()->startOfMonth();
        $sampai = $request->date('sampai') ?? today();

        $rujukans = Rujukan::with(['kunjungan.pasien', 'kunjungan.poli', 'kunjungan.dokter', 'kunjungan.diagnosas.icd10'])
            ->whereHas('kunjungan', fn ($q) => $q->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()]))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->q, fn ($q, $s) => $q->whereHas('kunjungan.pasien', fn ($w) => $w->cari($s)))
            ->latest('id')->paginate(20)->withQueryString();

        return view('rujukan.index', compact('rujukans', 'dari', 'sampai'));
    }

    public function cetak(Rujukan $rujukan)
    {
        $rujukan->kunjungan->pastikanBolehCetakSurat(request()->user());

        $rujukan->load(['kunjungan.pasien.penjamin', 'kunjungan.poli', 'kunjungan.dokter', 'kunjungan.pemeriksaan',
            'kunjungan.diagnosas.icd10', 'kunjungan.resep.items.obat', 'kunjungan.tindakans.tindakan']);

        return view('rujukan.cetak', [
            'r' => $rujukan,
            'klinik' => Outlet::aktif()->identitas(),
        ]);
    }
}
