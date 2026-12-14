<x-layouts.app title="Daftar peserta MCU">
    <a href="{{ route('mcu.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Medical Check-up</a>
    <x-page-header title="Daftar peserta MCU" subtitle="Perorangan atau rombongan perusahaan sekaligus. Order lab & radiologi isi paket dibuat otomatis." />

    @if($pakets->isEmpty())
        <div class="card"><div class="card-body text-sm">Belum ada paket MCU aktif. Dokter dapat membuat paket di menu <b>Paket MCU</b>.</div></div>
    @else
    <form method="POST" action="{{ route('mcu.store') }}" class="grid gap-6 xl:grid-cols-3" x-data="{ peserta: [], paket: @js((int) old('paket_id', $pakets->first()->id)) }">
        @csrf
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Paket</div></div>
                <div class="card-body grid gap-3 sm:grid-cols-2">
                    @foreach($pakets as $pk)
                        <label class="cursor-pointer rounded-xl p-4 ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:ring-brand-400">
                            <input type="radio" name="paket_id" value="{{ $pk->id }}" x-model.number="paket" class="sr-only">
                            <div class="flex items-start justify-between gap-2"><div class="font-bold">{{ $pk->nama }}</div><div class="text-sm font-semibold text-brand-700">Rp {{ number_format($pk->tarif, 0, ',', '.') }}</div></div>
                            <div class="mt-1 text-xs text-slate-500">Pemeriksaan fisik + {{ $pk->paketItems->pluck('nama')->join(', ') }}</div>
                        </label>
                    @endforeach
                    @error('paket_id')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Peserta <span class="text-sm font-normal text-slate-500" x-text="'(' + peserta.length + ')'"></span></div></div>
                <div class="card-body space-y-3">
                    <div x-data="lookup('{{ route('lookup.pasien') }}')" class="relative">
                        <input x-model="q" @input.debounce.300ms="search" @click.outside="open=false" class="input" placeholder="Cari pasien (nama / No. RM / NIK) lalu klik untuk menambahkan" autocomplete="off">
                        <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-72 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                            <template x-for="p in items" :key="p.id">
                                <button type="button" @click="if (!peserta.find(x => x.id === p.id)) peserta.push({ ...p, jabatan: '' }); q=''; open=false" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-brand-50">
                                    <span class="font-mono text-xs font-bold text-brand-700" x-text="p.no_rm"></span><span class="min-w-0 flex-1 truncate text-sm font-semibold" x-text="p.nama + ' · ' + p.umur"></span>
                                </button>
                            </template>
                            <div x-show="!items.length" class="px-3 py-3 text-sm text-slate-500">Tidak ditemukan — daftarkan pasien baru di Data Pasien.</div>
                        </div>
                    </div>
                    <template x-for="(p, i) in peserta" :key="p.id">
                        <div class="flex items-center gap-3 rounded-xl bg-slate-50 px-3 py-2">
                            <input type="hidden" :name="`peserta[${i}][pasien_id]`" :value="p.id">
                            <span class="w-6 text-xs text-slate-400" x-text="i + 1"></span>
                            <div class="min-w-0 flex-1"><div class="truncate text-sm font-semibold" x-text="p.nama"></div><div class="text-xs text-slate-500" x-text="'RM ' + p.no_rm + ' · ' + p.umur"></div></div>
                            <input :name="`peserta[${i}][jabatan]`" x-model="p.jabatan" class="input w-48 py-1.5 text-sm" placeholder="Jabatan / bagian">
                            <button type="button" @click="peserta.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button>
                        </div>
                    </template>
                    <p x-show="!peserta.length" class="text-sm text-slate-400">Belum ada peserta.</p>
                    @error('peserta')<p class="error">{{ $message }}</p>@enderror
                    @error('peserta.*.pasien_id')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Pemohon & pembayaran</div></div>
                <div class="card-body space-y-4">
                    <x-field name="keperluan" label="Keperluan" type="select" :options="\App\Models\McuPemeriksaan::KEPERLUAN" />
                    <div>
                        <x-field name="instansi" label="Perusahaan / instansi" list="daftar-instansi" placeholder="Kosongkan untuk perorangan" />
                        <datalist id="daftar-instansi">@foreach($instansi as $i)<option value="{{ $i }}">@endforeach</datalist>
                    </div>
                    <x-field name="penjamin_id" label="Dibayar oleh" type="select" :options="$penjamins->pluck('nama', 'id')->all()" :value="$penjamins->firstWhere('jenis', 'umum')?->id" required hint="Perusahaan: buat penjamin jenis perusahaan; harga paket khusus diatur di kelompok tarifnya." />
                    <x-field name="dokter_id" label="Dokter pemeriksa" type="select" :options="$dokters->mapWithKeys(fn ($d) => [$d->id => $d->nama.' — '.$d->poli->nama])->prepend('— Pilih dokter —', '')->all()" :value="$dokterMcu" required />
                </div>
            </div>
            <button class="btn btn-primary w-full py-3" :disabled="!peserta.length"><x-icon name="check" class="size-4" /> Daftarkan <span x-text="peserta.length"></span> peserta</button>
        </div>
    </form>
    @endif
</x-layouts.app>
