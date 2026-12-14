<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keluarkan sesi yang tidak boleh berlaku lagi:
 *  - akun sudah dinonaktifkan admin (status aktif sebelumnya hanya dicek saat login);
 *  - password sudah diganti/direset di perangkat lain (sesi lama di perangkat lain berakhir).
 *
 * Sidik password disimpan di sesi per pengguna. Perangkat yang mengganti password memperbarui sidiknya
 * setelah request selesai, sehingga hanya sesi di perangkat lain yang dikeluarkan.
 */
class AkunAktif
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $request->hasSession()) {
            $kunci = $this->kunciSesi($user);
            $tersimpan = $request->session()->get($kunci);

            if (! $user->is_active) {
                return $this->keluarkan($request, 'Akun Anda sudah dinonaktifkan. Hubungi administrator.');
            }
            if ($tersimpan !== null && ! hash_equals($tersimpan, $this->sidikPassword($user))) {
                return $this->keluarkan($request, 'Password akun Anda sudah diganti. Silakan login kembali.');
            }
        }

        $response = $next($request);

        if ($request->hasSession() && ($user = Auth::guard('web')->user())) {
            $request->session()->put($this->kunciSesi($user), $this->sidikPassword($user));
        }

        return $response;
    }

    private function kunciSesi(User $user): string
    {
        return 'sidik_password_'.$user->getAuthIdentifier();
    }

    private function sidikPassword(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }

    private function keluarkan(Request $request, string $pesan): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson()
            ? response()->json(['message' => $pesan], 401)
            : redirect()->route('login')->withErrors(['login' => $pesan]);
    }
}
