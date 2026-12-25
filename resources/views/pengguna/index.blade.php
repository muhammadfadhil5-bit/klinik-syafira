<x-layouts.app title="Pengguna">
    <x-page-header title="Pengguna & Hak Akses" subtitle="Akun petugas yang dapat masuk ke aplikasi.">
        <x-slot:actions><a href="{{ route('pengguna.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Pengguna</a></x-slot:actions>
    </x-page-header>
    <div class="card">
        <form class="flex flex-wrap gap-3 border-b border-slate-100 p-4">
            <input name="q" value="{{ request('q') }}" class="input max-w-xs" placeholder="Cari nama / username…">
            <select name="role" class="input w-auto" onchange="this.form.submit()"><option value="">Semua peran</option>@foreach($roles as $k => $v)<option value="{{ $k }}" @selected(request('role')==$k)>{{ $v }}</option>@endforeach</select>
            <select name="outlet_id" class="input w-auto" onchange="this.form.submit()"><option value="">Semua outlet</option>@foreach($outlets as $o)<option value="{{ $o->id }}" @selected(request('outlet_id')==$o->id)>{{ $o->kode }} — {{ $o->nama }}</option>@endforeach</select>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Outlet</th><th>Status</th><th>Login terakhir</th><th></th></tr></thead>
                <tbody>
                @foreach($users as $u)
                    <tr>
                        <td><div class="flex items-center gap-3"><span class="grid size-9 place-items-center rounded-xl bg-brand-100 text-xs font-bold text-brand-700">{{ $u->initials() }}</span><div><div class="font-semibold text-slate-800">{{ $u->name }}</div><div class="text-xs text-slate-400">{{ $u->email }}</div></div></div></td>
                        <td class="font-mono text-sm">{{ $u->username }}</td>
                        <td><x-badge :color="$u->role === 'admin' ? 'violet' : 'brand'">{{ $u->roleLabel() }}</x-badge>@foreach($u->akses_tambahan ?? [] as $akses) <x-badge>+ {{ \App\Models\User::AKSES_TAMBAHAN[$akses] ?? $akses }}</x-badge>@endforeach</td>
                        <td class="font-mono text-xs">{{ $u->role === 'admin' ? 'Semua' : ($u->outlets->pluck('kode')->join(', ') ?: '—') }}</td>
                        <td><x-badge :color="$u->is_active ? 'emerald' : 'slate'">{{ $u->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge></td>
                        <td class="text-xs text-slate-500">{{ $u->last_login_at?->diffForHumans() ?? 'Belum pernah' }}</td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                @if(! auth()->user()->isAdminOutlet() || (in_array($u->role, \App\Models\User::PERAN_DIKELOLA_PIC, true) && $u->outlets->pluck('id')->diff($outlets->pluck('id'))->isEmpty()))
                                <a href="{{ route('pengguna.edit', $u) }}" class="btn btn-ghost btn-sm"><x-icon name="edit" class="size-4" /></a>
                                @if($u->is_active && ! $u->is(auth()->user()))
                                    <form method="POST" action="{{ route('pengguna.destroy', $u) }}" onsubmit="return confirm('Nonaktifkan akun {{ $u->username }}?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-rose-600" title="Nonaktifkan"><x-icon name="x" class="size-4" /></button></form>
                                @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($users->hasPages())<div class="border-t border-slate-100 p-4">{{ $users->links() }}</div>@endif
    </div>
</x-layouts.app>
