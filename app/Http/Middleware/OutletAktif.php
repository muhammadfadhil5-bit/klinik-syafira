<?php

namespace App\Http\Middleware;

use App\Models\Outlet;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Menetapkan outlet aktif untuk request web dari sesi pengguna (versi satu server cloud).
 * Dijalankan sebelum route model binding agar data outlet lain tidak dapat dibuka lewat URL.
 */
class OutletAktif
{
    public const SESI = 'outlet_id';

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user) {
            Outlet::pakai(Outlet::bawaan());
            return $next($request);
        }

        $izin = $user->outletDiizinkan();
        if ($izin->isEmpty()) {
            Auth::logout();
            $request->session()->invalidate();
            return redirect()->route('login')->withErrors(['login' => 'Akun Anda belum ditugaskan ke outlet mana pun. Hubungi administrator.']);
        }

        $outlet = $izin->firstWhere('id', (int) $request->session()->get(self::SESI))
            ?? $izin->first(fn (Outlet $o) => $o->isBawaan())
            ?? $izin->first();
        $request->session()->put(self::SESI, $outlet->id);
        Outlet::pakai($outlet);
        view()->share('outletAktif', $outlet);
        view()->share('outletPilihan', $izin);

        return $next($request);
    }
}
