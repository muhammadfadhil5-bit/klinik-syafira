<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Kelola akun petugas. Administrator pusat: semua akun & peran.
 * Admin Outlet (PIC): hanya petugas di outlet yang ditugaskan kepadanya, dengan peran operasional (lihat User::PERAN_DIKELOLA_PIC).
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $saya = $request->user();
        $outletIds = $this->outletDikelola($saya)->pluck('id');

        $users = User::with('outlets:id,kode')
            ->when($saya->isAdminOutlet(), fn ($q) => $q->where('role', '!=', 'admin')->where('role', '!=', 'auditor')
                ->whereHas('outlets', fn ($x) => $x->whereIn('outlets.id', $outletIds)))
            ->when($request->outlet_id, fn ($q, $o) => $q->where(fn ($w) => $w->where('role', 'admin')->orWhereHas('outlets', fn ($x) => $x->whereKey($o))))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('username', 'like', "%$s%")))
            ->when($request->role, fn ($q, $r) => $q->where('role', $r))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('pengguna.index', ['users' => $users, 'outlets' => $this->outletDikelola($saya), 'roles' => $saya->isAdminOutlet() ? User::ROLES : $saya->peranYangBolehDikelola()]);
    }

    public function create(Request $request): View
    {
        return view('pengguna.form', ['user' => new User(['role' => 'pendaftaran', 'is_active' => true]), 'outlets' => $this->outletDikelola($request->user()),
            'terpilih' => [Outlet::aktif()->id], 'roles' => $request->user()->peranYangBolehDikelola()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        User::create(collect($data)->except('outlets')->all())->outlets()->sync($data['outlets'] ?? []);

        return redirect()->route('pengguna.index')->with('success', 'Pengguna ditambahkan.');
    }

    public function edit(Request $request, User $user): View
    {
        $this->pastikanBolehKelola($request->user(), $user);

        return view('pengguna.form', ['user' => $user, 'outlets' => $this->outletDikelola($request->user()), 'terpilih' => $user->outlets()->pluck('outlets.id')->all(),
            'roles' => $request->user()->peranYangBolehDikelola()]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->pastikanBolehKelola($request->user(), $user);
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

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->pastikanBolehKelola($request->user(), $user);
        if ($user->is(auth()->user())) {
            return back()->with('error', 'Tidak dapat menghapus akun sendiri.');
        }
        $user->update(['is_active' => false]);

        return back()->with('success', "Akun {$user->username} dinonaktifkan.");
    }

    /** @return Collection<int, Outlet> */
    private function outletDikelola(User $saya): Collection
    {
        return $saya->isAdminOutlet() ? $saya->outlets()->orderBy('kode')->get() : Outlet::orderBy('kode')->get();
    }

    /** PIC hanya boleh mengubah petugas berperan operasional yang seluruh penugasannya ada di outlet PIC. */
    private function pastikanBolehKelola(User $saya, User $user): void
    {
        if (! $saya->isAdminOutlet()) {
            return;
        }
        $outletSaya = $this->outletDikelola($saya)->pluck('id');
        $outletDia = $user->outlets()->pluck('outlets.id');
        abort_unless(in_array($user->role, User::PERAN_DIKELOLA_PIC, true) && $outletDia->isNotEmpty() && $outletDia->diff($outletSaya)->isEmpty(), 403,
            'Akun ini dikelola administrator pusat (peran manajemen atau bertugas juga di outlet lain).');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $saya = $request->user();

        return $request->validate([
            'name' => 'required|string|max:100',
            'username' => ['required', 'alpha_dash', 'max:50', Rule::unique('users')->ignore($user)],
            'email' => ['required', 'email', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(array_keys($saya->peranYangBolehDikelola()))],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
            'outlets' => [in_array($request->role, ['admin', 'auditor'], true) ? 'nullable' : 'required', 'array'],
            'outlets.*' => ['integer', Rule::in($this->outletDikelola($saya)->pluck('id')->all())],
            'akses_tambahan' => 'array',
            'akses_tambahan.*' => [Rule::in(array_keys(User::AKSES_TAMBAHAN))],
        ], ['outlets.required' => 'Pilih minimal satu outlet tempat petugas bertugas.', 'outlets.*.in' => 'Outlet yang dipilih di luar outlet yang Anda kelola.'])
            // Kotak yang tidak dicentang tidak terkirim: kosong berarti semua akses tambahan dicabut
            + ['is_active' => $request->boolean('is_active'), 'akses_tambahan' => array_values((array) $request->input('akses_tambahan', []))];
    }
}
