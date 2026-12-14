<?php

namespace App\Http\Middleware;

use App\Models\OrderPenunjang;
use App\Models\Outlet;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman modul hanya bisa dibuka bila layanannya dicentang di pengaturan outlet aktif.
 * Pemakaian: ->middleware('layanan:laboratorium'), atau 'layanan:penunjang' untuk route ber-parameter {jenis} lab|rad.
 */
class LayananOutlet
{
    public function handle(Request $request, Closure $next, string $layanan): Response
    {
        if ($layanan === 'penunjang') {
            $layanan = OrderPenunjang::LAYANAN[(string) $request->route('jenis')] ?? abort(404);
        }
        abort_unless(Outlet::aktif()->punyaLayanan($layanan), 404,
            'Layanan '.(Outlet::LAYANAN[$layanan][0] ?? $layanan).' tidak aktif di outlet ini. Aktifkan di Pengaturan Outlet → Layanan yang tersedia.');

        return $next($request);
    }
}
