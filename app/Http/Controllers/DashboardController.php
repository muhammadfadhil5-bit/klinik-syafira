<?php

namespace App\Http\Controllers;

use App\Http\Middleware\OutletAktif;
use App\Models\Kunjungan;
use App\Models\KunjunganDiagnosa;
use App\Models\Obat;
use App\Models\Outlet;
use App\Models\Pasien;
use App\Models\Pembayaran;
use App\Models\Poli;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        if (OutletAktif::modePusat($request)) {
            return redirect()->route('erp.dashboard', ['outlet' => 'semua']);
        }

        $today = today();
        $kunjHariIni = Kunjungan::hariIni()->hadir();

        $stats = [
            'kunjungan' => (clone $kunjHariIni)->count(),
            'menunggu' => (clone $kunjHariIni)->whereIn('status', ['menunggu', 'dipanggil'])->count(),
            'selesai' => (clone $kunjHariIni)->where('status', 'selesai')->count(),
            'pasien_baru' => Pasien::whereDate('created_at', $today)->count(),
            'pendapatan' => (float) Pembayaran::whereDate('created_at', $today)->sum(DB::raw('total - ditanggung_penjamin')),
            'total_pasien' => Pasien::count(),
            'obat_menipis' => Obat::active()->menipis()->count(),
        ];

        // Tren 14 hari
        $start = $today->copy()->subDays(13);
        $raw = Kunjungan::hadir()->whereDate('tanggal', '>=', $start)
            ->selectRaw('DATE(tanggal) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd');
        $tren = collect(range(0, 13))->map(function ($i) use ($start, $raw) {
            $d = $start->copy()->addDays($i);

            return ['label' => $d->translatedFormat('d M'), 'value' => (int) ($raw[$d->toDateString()] ?? 0)];
        });

        $perPoli = Poli::active()->withCount(['kunjungans as total' => fn ($q) => $q->hariIni()->hadir()])
            ->withCount(['kunjungans as menunggu' => fn ($q) => $q->hariIni()->whereIn('status', ['menunggu', 'dipanggil'])])
            ->get();

        $terbaru = Kunjungan::with(['pasien', 'poli', 'dokter'])->hariIni()->latest('id')->limit(8)->get();

        $topDiagnosa = KunjunganDiagnosa::query()
            ->join('kunjungans', 'kunjungans.id', '=', 'kunjungan_diagnosas.kunjungan_id')
            ->where('kunjungans.outlet_id', Outlet::aktif()->id)
            ->join('icd10s', 'icd10s.id', '=', 'kunjungan_diagnosas.icd10_id')
            ->whereDate('kunjungans.tanggal', '>=', $today->copy()->startOfMonth())
            ->selectRaw('icd10s.kode, icd10s.nama, COUNT(*) as total')
            ->groupBy('icd10s.kode', 'icd10s.nama')->orderByDesc('total')->limit(5)->get();

        $obatMenipis = Obat::active()->menipis()->orderBy('stok')->limit(5)->get();

        return view('dashboard', compact('stats', 'tren', 'perPoli', 'terbaru', 'topDiagnosa', 'obatMenipis'));
    }
}
