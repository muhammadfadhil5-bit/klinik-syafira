<x-layouts.app title="Profil Saya">
    <x-page-header title="Profil Saya" subtitle="Ubah nama, email, dan password akun Anda." />
    <form method="POST" class="card max-w-2xl">
        @csrf @method('PUT')
        <div class="card-body grid gap-4 sm:grid-cols-2">
            <x-field name="name" label="Nama lengkap" :value="$user->name" required />
            <x-field name="email" label="Email" type="email" :value="$user->email" required />
            <div class="sm:col-span-2 grid gap-1 rounded-xl bg-slate-50 p-4 text-sm">
                <div><span class="text-slate-500">Username:</span> <b>{{ $user->username }}</b></div>
                <div><span class="text-slate-500">Peran:</span> <b>{{ $user->roleLabel() }}</b></div>
            </div>
            <div class="sm:col-span-2 border-t border-slate-100 pt-4 text-sm font-bold text-slate-800">Ganti password <span class="font-normal text-slate-400">(kosongkan bila tidak diubah)</span></div>
            <x-field name="current_password" label="Password lama" type="password" class="sm:col-span-2" />
            <x-field name="password" label="Password baru" type="password" hint="Minimal 8 karakter." />
            <x-field name="password_confirmation" label="Ulangi password baru" type="password" />
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary">Simpan</button></div>
    </form>
</x-layouts.app>
