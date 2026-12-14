<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\User;
use App\Services\AuditOwner;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menu audit untuk Owner / Auditor (read-only, lintas outlet).
 * Membuka halaman audit juga tercatat di log aktivitas.
 */
class AuditController extends Controller
{
    /** @return array{0: Carbon, 1: Carbon, 2: array<int, int>} */
    private function filter(Request $request): array
    {
        $dari = $request->date('dari') ?? today()->subDays(6);
        $sampai = $request->date('sampai') ?? today();
        if ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $semua = Outlet::orderBy('kode')->pluck('id')->all();
        $outletIds = $request->filled('outlet_id') ? array_values(array_intersect($semua, [(int) $request->outlet_id])) : $semua;

        return [$dari, $sampai, $outletIds];
    }

    /** @return array<string, mixed> */
    private function dasar(Request $request): array
    {
        [$dari, $sampai, $outletIds] = $this->filter($request);

        return ['dari' => $dari, 'sampai' => $sampai, 'outletIds' => $outletIds, 'outlets' => Outlet::orderBy('kode')->get(),
            'audit' => new AuditOwner($dari, $sampai, $outletIds)];
    }

    public function index(Request $request): View
    {
        $d = $this->dasar($request);
        $pengecualian = $d['audit']->pengecualian();

        return view('audit.index', $d + [
            'ringkasan' => $d['audit']->ringkasan($pengecualian),
            'teratas' => $pengecualian->where('bobot', 3)->take(10),
            'kepatuhan' => $d['audit']->kepatuhanRme()->take(5),
        ]);
    }

    public function pengecualian(Request $request): View
    {
        $d = $this->dasar($request);
        $daftar = $d['audit']->pengecualian()
            ->when($request->jenis, fn ($c, $j) => $c->where('jenis', $j))
            ->when($request->bobot, fn ($c, $b) => $c->where('bobot', (int) $b));

        return view('audit.pengecualian', $d + ['daftar' => $daftar, 'jenisList' => $d['audit']->pengecualian()->pluck('jenis')->unique()->sort()->values()]);
    }

    public function kepatuhan(Request $request): View
    {
        $d = $this->dasar($request);

        return view('audit.kepatuhan', $d + ['kepatuhan' => $d['audit']->kepatuhanRme(), 'akses' => $d['audit']->aksesRmeTidakLazim()]);
    }

    public function aktivitas(Request $request): View
    {
        $d = $this->dasar($request);

        return view('audit.aktivitas', $d + [
            'logs' => $this->queryLog($request, $d)->latest('id')->paginate(50)->withQueryString(),
            'users' => User::orderBy('name')->get(['id', 'name', 'username', 'role']),
        ]);
    }

    public function detail(AuditLog $log): View
    {
        return view('audit.detail', ['log' => $log->load(['user', 'outlet']),
            'riwayat' => $log->objek_tipe ? AuditLog::where('objek_tipe', $log->objek_tipe)->where('objek_id', $log->objek_id)->latest('id')->limit(30)->get() : collect()]);
    }

    /** Unduh log aktivitas (CSV) sesuai filter. */
    public function ekspor(Request $request): StreamedResponse
    {
        $d = $this->dasar($request);
        $query = $this->queryLog($request, $d)->oldest('id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Waktu', 'Outlet', 'Pengguna', 'Kategori', 'Aksi', 'Objek', 'Keterangan', 'Sebelum', 'Sesudah', 'IP']);
            $outlets = Outlet::pluck('kode', 'id');
            $query->chunk(1000, function ($logs) use ($out, $outlets): void {
                foreach ($logs as $l) {
                    fputcsv($out, [$l->created_at->format('Y-m-d H:i:s'), $outlets[$l->outlet_id] ?? '', $l->user_nama, $l->kategori, $l->aksi, $l->objekLabel(),
                        $l->keterangan, $l->sebelum ? json_encode($l->sebelum) : '', $l->sesudah ? json_encode($l->sesudah) : '', $l->ip]);
                }
            });
            fclose($out);
        }, 'audit-'.$d['dari']->format('Ymd').'-'.$d['sampai']->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @param  array<string, mixed>  $d */
    private function queryLog(Request $request, array $d)
    {
        return AuditLog::query()
            ->whereBetween('created_at', [$d['dari']->copy()->startOfDay(), $d['sampai']->copy()->endOfDay()])
            ->where(fn ($q) => $q->whereIn('outlet_id', $d['outletIds'])->orWhereNull('outlet_id'))
            ->when($request->user_id, fn ($q, $u) => $q->where('user_id', $u))
            ->when($request->kategori, fn ($q, $k) => $q->where('kategori', $k))
            ->when($request->aksi, fn ($q, $a) => $q->where('aksi', $a))
            ->when($request->objek, fn ($q, $o) => $q->where('objek_tipe', 'like', '%\\'.$o))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('keterangan', 'like', "%$s%")->orWhere('user_nama', 'like', "%$s%")->orWhere('ip', $s)));
    }
}
