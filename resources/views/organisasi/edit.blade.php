<x-layouts.app title="Organisasi">
    <x-page-header title="Organisasi" subtitle="Manajemen / badan usaha yang menaungi seluruh outlet klinik." >
        <x-slot:actions><a href="{{ route('outlet.index') }}" class="btn btn-secondary"><x-icon name="layers" class="size-4" /> Kelola Outlet</a></x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
        <form method="POST" enctype="multipart/form-data" class="card">
            @csrf @method('PUT')
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <x-field name="nama" label="Nama organisasi / grup klinik" :value="$organisasi->nama" required class="sm:col-span-2" />
                <x-field name="nama_badan_hukum" label="Nama badan hukum" :value="$organisasi->nama_badan_hukum" placeholder="PT / Yayasan / CV" />
                <x-field name="npwp" label="NPWP" :value="$organisasi->npwp" />
                <x-field name="alamat" label="Alamat kantor manajemen" type="textarea" :value="$organisasi->alamat" class="sm:col-span-2" />
                <x-field name="telepon" label="Telepon" :value="$organisasi->telepon" />
                <x-field name="email" label="Email" type="email" :value="$organisasi->email" />
                <x-field name="penanggung_jawab" label="Pemilik / penanggung jawab" :value="$organisasi->penanggung_jawab" class="sm:col-span-2" />
                <div class="sm:col-span-2" x-data="{ pratinjau: @js($organisasi->logoUrl()), hapus: false }">
                    <span class="label">Logo organisasi</span>
                    <div class="mt-1 flex items-center gap-4">
                        <div class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-50 ring-1 ring-slate-200">
                            <template x-if="pratinjau && !hapus"><img :src="pratinjau" alt="Logo" class="size-full object-contain"></template>
                            <template x-if="!pratinjau || hapus"><x-icon name="heart" class="size-6 text-slate-300" /></template>
                        </div>
                        <div class="space-y-1.5">
                            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="block text-sm"
                                   @change="const f = $event.target.files[0]; if (f) { pratinjau = URL.createObjectURL(f); hapus = false }">
                            @if($organisasi->logo_path)
                                <label class="flex items-center gap-2 text-xs text-rose-600"><input type="hidden" name="hapus_logo" value="0"><input type="checkbox" name="hapus_logo" value="1" x-model="hapus" class="size-3.5 rounded border-slate-300"> Hapus logo</label>
                            @endif
                        </div>
                    </div>
                    <p class="hint">PNG/JPG/WebP, maks. 1 MB. Bersama nama organisasi, tampil di halaman login dan sidebar server pusat. Cetakan & layar antrean tetap memakai logo outlet.</p>
                    @error('logo')<p class="error">{{ $message }}</p>@enderror
                </div>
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
