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

    /** Sesi mode Pusat (tampilan manajemen gabungan). Belum ada di sesi = baru login → bawaan aktif bagi yang berhak. */
    public const SESI_PUSAT = 'mode_pusat';

    /** Pengguna sedang berada di mode Pusat (dihitung per request oleh middleware ini). */
    public static function modePusat(Request $request): bool
    {
        return (bool) $request->attributes->get(self::SESI_PUSAT, false);
    }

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

        $bisaPusat = $user->bisaModePusat($izin);
        if (! $request->session()->has(self::SESI_PUSAT)) {
            $request->session()->put(self::SESI_PUSAT, $bisaPusat);
        }
        $pusat = $bisaPusat && $request->session()->get(self::SESI_PUSAT);
        $request->attributes->set(self::SESI_PUSAT, $pusat);
        view()->share('bisaModePusat', $bisaPusat);
        view()->share('modePusat', $pusat);

        return $next($request);
    }
}
