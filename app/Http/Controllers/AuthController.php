<?php

namespace App\Http\Controllers;

use App\Http\Middleware\OutletAktif;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Cookie perangkat: cabang terakhir yang dipakai login di komputer ini. */
    public const COOKIE_CABANG = 'cabang_login';

    /** Nilai pilihan cabang untuk tampilan manajemen gabungan. */
    public const PUSAT = 'pusat';

    /**
     * Halaman login. Setiap cabang punya alamat sendiri (/login/{kode}) agar komputer cabang bisa
     * di-bookmark; tanpa kode, dipakai cabang terakhir di perangkat ini.
     */
    public function showLogin(Request $request, ?string $kode = null)
    {
        $cabangs = Outlet::active()->orderBy('kode')->get();
        $pilihan = $kode !== null ? strtolower($kode) : (string) $request->cookie(self::COOKIE_CABANG, '');
        $cabang = $cabangs->first(fn (Outlet $o) => strtolower($o->kode) === $pilihan);
        $pusat = $pilihan === self::PUSAT && $cabangs->count() > 1;
        if ($kode !== null && ! $cabang && ! $pusat) {
            return redirect()->route('login')->withErrors(['cabang' => 'Cabang "'.strtoupper($kode).'" tidak ditemukan atau sedang nonaktif.']);
        }
        if ($cabang) {
            Outlet::pakai($cabang);
        }

        $a = random_int(1, 9);
        $b = random_int(1, 9);
        $request->session()->put('captcha_answer', $a + $b);

        return view('auth.login', [
            'captcha' => "$a + $b",
            'cabangs' => $cabangs,
            'cabangDipilih' => $pusat ? self::PUSAT : $cabang?->kode,
        ]);
    }

    public function login(Request $request)
    {
        $cabangs = Outlet::active()->orderBy('kode')->get();
        $wajibPilih = $cabangs->count() > 1;
        $data = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
            'captcha' => 'required|integer',
            'cabang' => [$wajibPilih ? 'required' : 'nullable', 'string', 'in:'.$cabangs->pluck('kode')->push(self::PUSAT)->implode(',')],
        ], ['cabang.required' => 'Pilih cabang tempat Anda bertugas.', 'cabang.in' => 'Cabang tidak dikenal atau sedang nonaktif.'],
            ['login' => 'username / email', 'captcha' => 'kode verifikasi']);

        $answer = $request->session()->pull('captcha_answer');
        if ($answer === null || (int) $data['captcha'] !== (int) $answer) {
            throw ValidationException::withMessages(['captcha' => 'Kode verifikasi salah.']);
        }

        $pusat = ($data['cabang'] ?? null) === self::PUSAT;
        $cabang = $pusat ? null : $cabangs->firstWhere('kode', $data['cabang'] ?? null);
        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $credentials = [$field => $data['login'], 'password' => $data['password'], 'is_active' => true];

        // Akun hanya boleh masuk ke cabang tempatnya ditugaskan; gagal dicatat sebagai login gagal di audit
        $tolakCabang = null;
        $bolehMasuk = function (User $user) use ($pusat, $cabang, &$tolakCabang): bool {
            if ($pusat && ! $user->bisaModePusat()) {
                $tolakCabang = 'Akun Anda tidak memiliki akses Pusat (manajemen). '.$this->daftarCabang($user);
            } elseif ($cabang && ! $user->bolehAksesOutlet($cabang)) {
                $tolakCabang = "Akun Anda tidak terdaftar di cabang {$cabang->kode} · {$cabang->nama}. ".$this->daftarCabang($user);
            }

            return $tolakCabang === null;
        };

        if (! Auth::attemptWhen($credentials, $bolehMasuk, $request->boolean('remember'))) {
            throw ValidationException::withMessages($tolakCabang
                ? ['cabang' => $tolakCabang]
                : ['login' => 'Username/email atau password salah, atau akun nonaktif.']);
        }

        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();
        if ($pusat) {
            $request->session()->put(OutletAktif::SESI_PUSAT, true);
        } elseif ($cabang) {
            $request->session()->put(OutletAktif::SESI, $cabang->id);
            $request->session()->put(OutletAktif::SESI_PUSAT, false);
        }
        if ($wajibPilih) {
            cookie()->queue(self::COOKIE_CABANG, strtolower($data['cabang']), 60 * 24 * 365);
        }

        return redirect()->intended(route('dashboard'));
    }

    /** Petunjuk cabang yang boleh dibuka akun ini (ditampilkan hanya setelah password terbukti benar). */
    private function daftarCabang(User $user): string
    {
        $izin = $user->outletDiizinkan();

        return $izin->isEmpty()
            ? 'Akun belum ditugaskan ke cabang mana pun; hubungi administrator.'
            : 'Silakan pilih: '.$izin->map(fn (Outlet $o) => "{$o->kode} · {$o->nama}")->implode(', ').'.';
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function profil(Request $request)
    {
        return view('auth.profil', ['user' => $request->user()]);
    }

    public function updateProfil(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'current_password' => 'nullable|required_with:password|current_password',
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ], [], ['current_password' => 'password lama']);

        $user->fill(['name' => $data['name'], 'email' => $data['email']]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}
