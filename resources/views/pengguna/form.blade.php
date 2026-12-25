<x-layouts.app :title="$user->exists ? 'Ubah Pengguna' : 'Tambah Pengguna'" :hideErrors="true">
    <x-page-header :title="$user->exists ? 'Ubah Pengguna' : 'Tambah Pengguna'">
        <x-slot:actions><a href="{{ route('pengguna.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>
    <form method="POST" action="{{ $user->exists ? route('pengguna.update', $user) : route('pengguna.store') }}" class="card max-w-2xl">
        @csrf @if($user->exists) @method('PUT') @endif
        <div class="card-body grid gap-4 sm:grid-cols-2">
            <x-field name="name" label="Nama lengkap" :value="$user->name" required class="sm:col-span-2" />
            <x-field name="username" label="Username" :value="$user->username" required hint="Huruf, angka, - dan _" />
            <x-field name="email" label="Email" type="email" :value="$user->email" required />
            <x-field name="role" label="Peran" type="select" :value="$user->role" :options="$roles" required class="sm:col-span-2" />
            <div class="sm:col-span-2">
                <span class="label">Outlet tempat bertugas</span>
                <div class="mt-1 grid gap-2 sm:grid-cols-2">
                    @foreach($outlets as $o)
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm"><input type="checkbox" name="outlets[]" value="{{ $o->id }}" class="size-4 rounded border-slate-300 text-brand-600" @checked(in_array($o->id, old('outlets', $terpilih)))>
                            <span class="font-mono font-bold text-brand-700">{{ $o->kode }}</span> {{ $o->nama }} @unless($o->is_active)<x-badge>Nonaktif</x-badge>@endunless</label>
                    @endforeach
                </div>
                <p class="hint">Administrator dapat membuka semua outlet. Petugas hanya dapat masuk ke outlet yang dicentang.</p>
                @error('outlets')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <span class="label">Akses tambahan</span>
                <div class="mt-1 grid gap-2 sm:grid-cols-2">
                    @foreach(\App\Models\User::AKSES_TAMBAHAN as $kunci => $label)
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm"><input type="checkbox" name="akses_tambahan[]" value="{{ $kunci }}" class="size-4 rounded border-slate-300 text-brand-600" @checked(in_array($kunci, old('akses_tambahan', $user->akses_tambahan ?? [])))> {{ $label }}</label>
                    @endforeach
                </div>
                <p class="hint">Untuk petugas yang merangkap. Peran utama tetap, centang hanya menambah akses.</p>
            </div>
            <x-field name="password" label="Password" type="password" :required="! $user->exists" :hint="$user->exists ? 'Kosongkan bila tidak diubah.' : 'Minimal 8 karakter.'" />
            <x-field name="password_confirmation" label="Ulangi password" type="password" />
            <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="size-4 rounded border-slate-300 text-brand-600" @checked(old('is_active', $user->is_active))> Akun aktif</label>
        </div>
        <div class="rounded-b-2xl border-t border-slate-100 bg-slate-50 px-5 py-3 text-xs text-slate-500">
            <b>Hak akses:</b> Pendaftaran → pasien, pendaftaran, antrean · Perawat/Dokter → antrean, pemeriksaan, pasien · Apoteker → farmasi &amp; stok · Kasir → kasir &amp; laporan · Admin Outlet (PIC) → data master, petugas, setelan operasional & menu non-klinis di outletnya · Administrator → semua menu.
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary">Simpan</button></div>
    </form>
</x-layouts.app>
