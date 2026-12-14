<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with('outlets:id,kode')
            ->when($request->outlet_id, fn ($q, $o) => $q->where(fn ($w) => $w->where('role', 'admin')->orWhereHas('outlets', fn ($x) => $x->whereKey($o))))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('username', 'like', "%$s%")))
            ->when($request->role, fn ($q, $r) => $q->where('role', $r))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('pengguna.index', ['users' => $users, 'outlets' => Outlet::orderBy('kode')->get()]);
    }

    public function create()
    {
        return view('pengguna.form', ['user' => new User(['role' => 'pendaftaran', 'is_active' => true]), 'outlets' => Outlet::orderBy('kode')->get(),
            'terpilih' => [Outlet::aktif()->id]]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        User::create(collect($data)->except('outlets')->all())->outlets()->sync($data['outlets'] ?? []);

        return redirect()->route('pengguna.index')->with('success', 'Pengguna ditambahkan.');
    }

    public function edit(User $user)
    {
        return view('pengguna.form', ['user' => $user, 'outlets' => Outlet::orderBy('kode')->get(), 'terpilih' => $user->outlets()->pluck('outlets.id')->all()]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        if ($user->is(auth()->user()) && ($data['role'] !== 'admin' || ! $data['is_active'])) {
            return back()->with('error', 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.');
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update(collect($data)->except('outlets')->all());
        $user->outlets()->sync($data['outlets'] ?? []);

        return redirect()->route('pengguna.index')->with('success', 'Pengguna diperbarui.');
    }

    public function destroy(User $user)
    {
        if ($user->is(auth()->user())) {
            return back()->with('error', 'Tidak dapat menghapus akun sendiri.');
        }
        $user->update(['is_active' => false]);

        return back()->with('success', "Akun {$user->username} dinonaktifkan.");
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'username' => ['required', 'alpha_dash', 'max:50', Rule::unique('users')->ignore($user)],
            'email' => ['required', 'email', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
            'outlets' => [in_array($request->role, ['admin', 'auditor'], true) ? 'nullable' : 'required', 'array'],
            'outlets.*' => 'integer|exists:outlets,id',
        ], ['outlets.required' => 'Pilih minimal satu outlet tempat petugas bertugas.']) + ['is_active' => $request->boolean('is_active')];
    }
}
