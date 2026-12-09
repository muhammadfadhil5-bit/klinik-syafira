<x-layouts.app title="Organisasi">
    <x-page-header title="Organisasi" subtitle="Manajemen / badan usaha yang menaungi seluruh outlet klinik." >
        <x-slot:actions><a href="{{ route('outlet.index') }}" class="btn btn-secondary"><x-icon name="layers" class="size-4" /> Kelola Outlet</a></x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
        <form method="POST" class="card">
            @csrf @method('PUT')
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <x-field name="nama" label="Nama organisasi / grup klinik" :value="$organisasi->nama" required class="sm:col-span-2" />
                <x-field name="nama_badan_hukum" label="Nama badan hukum" :value="$organisasi->nama_badan_hukum" placeholder="PT / Yayasan / CV" />
                <x-field name="npwp" label="NPWP" :value="$organisasi->npwp" />
                <x-field name="alamat" label="Alamat kantor manajemen" type="textarea" :value="$organisasi->alamat" class="sm:col-span-2" />
                <x-field name="telepon" label="Telepon" :value="$organisasi->telepon" />
                <x-field name="email" label="Email" type="email" :value="$organisasi->email" />
                <x-field name="penanggung_jawab" label="Pemilik / penanggung jawab" :value="$organisasi->penanggung_jawab" class="sm:col-span-2" />
            </div>
            <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary">Simpan Organisasi</button></div>
        </form>

        <div class="card self-start">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-slate-800">Outlet ({{ $organisasi->outlets->count() }})</h2>
                <a href="{{ route('outlet.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" class="size-4" /> Outlet</a>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach($organisasi->outlets as $o)
                    <li class="flex items-center gap-3 px-5 py-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 font-mono text-lg font-black text-brand-700 ring-1 ring-brand-100">{{ $o->kode }}</span>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('outlet.edit', $o) }}" class="block truncate font-semibold text-slate-800 hover:text-brand-700">{{ $o->nama }}</a>
                            <div class="text-xs text-slate-500">{{ $o->profilLayanan() }} · {{ $o->layananLabel() }} · {{ $o->users_count }} petugas</div>
                        </div>
                        @unless($o->is_active)<x-badge>Nonaktif</x-badge>@endunless
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</x-layouts.app>
