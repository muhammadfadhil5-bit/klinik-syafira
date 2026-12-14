<x-layouts.app title="Panggilan ambulans">
    <a href="{{ route('ambulans.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Ambulans</a>
    <x-page-header title="Panggilan ambulans" subtitle="Catat permintaan, pilih armada siap, lalu berangkatkan dari halaman tugas." />

    <form method="POST" action="{{ route('ambulans.store') }}" class="grid gap-6 xl:grid-cols-3" x-data="{ mode: @js(old('mode', 'lama')), pasien: null, jenis: @js(old('jenis', 'gawat_darurat')) }">
        @csrf
        <input type="hidden" name="mode" :value="mode">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Jenis layanan</div></div>
                <div class="card-body grid gap-2 sm:grid-cols-4">
                    @foreach(\App\Models\AmbulansTugas::JENIS as $v => $l)
                        <label class="cursor-pointer rounded-xl px-3 py-3 text-center text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400">
                            <input type="radio" name="jenis" value="{{ $v }}" x-model="jenis" class="sr-only">{{ $l }}</label>
                    @endforeach
                    <label x-show="jenis !== 'gawat_darurat'" class="flex items-center gap-2 text-sm sm:col-span-4"><input type="checkbox" name="darurat" value="1" class="rounded text-rose-600" @checked(old('darurat'))> Tandai darurat (prioritas & waktu tanggap dipantau)</label>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <div class="card-title">Pasien</div>
                    <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                        <button type="button" @click="mode='lama'" :class="mode==='lama' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="rounded-lg px-3 py-1.5">Pasien lama</button>
                        <button type="button" @click="mode='baru'" :class="mode==='baru' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="rounded-lg px-3 py-1.5">Pasien baru</button>
                    </div>
                </div>
                <div class="card-body">
                    <div x-show="mode==='lama'">
                        <div x-show="!pasien" x-data="lookup('{{ route('lookup.pasien') }}')" class="relative">
                            <input x-model="q" @input.debounce.300ms="search" @click.outside="open=false" class="input" placeholder="Cari nama / No. RM / NIK" autocomplete="off">
                            <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-72 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                <template x-for="p in items" :key="p.id">
                                    <button type="button" @click="pasien = p; open = false" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-brand-50">
                                        <span class="font-mono text-xs font-bold text-brand-700" x-text="p.no_rm"></span><span class="min-w-0 flex-1 truncate text-sm font-semibold" x-text="p.nama + ' · ' + p.umur"></span>
                                    </button>
                                </template>
                                <div x-show="!items.length" class="px-3 py-3 text-sm text-slate-500">Tidak ditemukan — gunakan "Pasien baru".</div>
                            </div>
                        </div>
                        <template x-if="pasien">
                            <div class="flex items-center gap-3 rounded-xl bg-brand-50 p-3 ring-1 ring-brand-200">
                                <input type="hidden" name="pasien_id" :value="pasien.id">
                                <div class="min-w-0 flex-1"><div class="truncate font-bold" x-text="pasien.nama"></div><div class="text-xs text-slate-500" x-text="'RM ' + pasien.no_rm + ' · ' + pasien.umur + (pasien.alamat ? ' · ' + pasien.alamat : '')"></div></div>
                                <button type="button" @click="pasien=null" class="btn btn-ghost btn-sm"><x-icon name="x" class="size-4" /></button>
                            </div>
                        </template>
                        @error('pasien_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div x-show="mode==='baru'" x-cloak class="grid gap-4 sm:grid-cols-3">
                        <x-field name="nama" label="Nama" placeholder="Bila tidak diketahui: Tn/Ny X" />
                        <x-field name="jenis_kelamin" label="Jenis kelamin" type="select" :options="['' => '— Pilih —', 'L' => 'Laki-laki', 'P' => 'Perempuan']" />
                        <x-field name="umur" label="Perkiraan umur (th)" type="number" min="0" max="120" />
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Rute & kondisi</div></div>
                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <x-field name="alamat_jemput" label="Alamat jemput" type="textarea" rows="2" required placeholder="Alamat lengkap & patokan" />
                    <x-field name="tujuan" label="Tujuan" type="textarea" rows="2" required placeholder="mis. IGD klinik, RSUD Kota, rumah duka" />
                    <x-field name="pemohon" label="Pemohon / penelepon" placeholder="Nama & hubungan" />
                    <x-field name="telepon" label="Telepon pemohon" inputmode="tel" />
                    <x-field name="kondisi" label="Kondisi pasien" type="textarea" rows="2" class="sm:col-span-2" placeholder="mis. Sesak napas, tidak sadar, terpasang infus & O₂" />
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Kru & armada</div></div>
                <div class="card-body space-y-4">
                    <x-field name="ambulans_id" label="Armada" type="select" :options="$armada->mapWithKeys(fn ($a) => [$a->id => $a->label().' — '.\App\Models\Ambulans::JENIS[$a->jenis]])->prepend($armada->isEmpty() ? '— Tidak ada armada siap —' : '— Pilih nanti —', '')->all()" />
                    <x-field name="sopir" label="Sopir" />
                    <x-field name="pendamping_id" label="Pendamping medis" type="select" :options="$pendamping->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->roleLabel().')'])->prepend('— Tanpa pendamping —', '')->all()" />
                </div>
            </div>
            <button class="btn btn-primary w-full py-3"><x-icon name="check" class="size-4" /> Catat panggilan</button>
        </div>
    </form>
</x-layouts.app>
