<?php

namespace App\Http\Middleware;

use App\Models\Outlet;
use App\Services\Bpjs\JknAntreanService;
use Closure;
use Illuminate\Http\Request;

/**
 * WS Antrean Mobile JKN per outlet: {APP_URL}/api/jkn/{kode-outlet}/... (atau /api/jkn/... untuk outlet bawaan).
 * Setiap outlet adalah faskes tersendiri dengan username/password WS sendiri.
 */
class JknOutlet
{
    public function handle(Request $request, Closure $next)
    {
        $kode = $request->route('outlet');
        $outlet = $kode === null ? Outlet::bawaan() : Outlet::where('kode', strtoupper((string) $kode))->first();
        if (! $outlet || ! $outlet->is_active || ! $outlet->modul('jkn')) {
            return response()->json(JknAntreanService::fail('Faskes tidak ditemukan atau layanan antrean online tidak aktif.'));
        }
        Outlet::pakai($outlet);
        $request->route()?->forgetParameter('outlet');

        return $next($request);
    }
}
