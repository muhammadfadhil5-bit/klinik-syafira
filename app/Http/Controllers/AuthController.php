<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Cabang tidak dipilih saat login: middleware OutletAktif menentukannya dari akun
     * (admin/manajer multi-cabang ke mode Pusat, petugas ke cabang tempatnya ditugaskan).
     */
    public function showLogin(Request $request)
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        $request->session()->put('captcha_answer', $a + $b);

        return view('auth.login', ['captcha' => "$a + $b"]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
            'captcha' => 'required|integer',
        ], [], ['login' => 'username / email', 'captcha' => 'kode verifikasi']);

        $answer = $request->session()->pull('captcha_answer');
        if ($answer === null || (int) $data['captcha'] !== (int) $answer) {
            throw ValidationException::withMessages(['captcha' => 'Kode verifikasi salah.']);
        }

        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $credentials = [$field => $data['login'], 'password' => $data['password'], 'is_active' => true];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['login' => 'Username/email atau password salah, atau akun nonaktif.']);
        }

        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('dashboard'));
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
