<x-layouts.app title="Pasien datang — IGD">
    <a href="{{ route('igd.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> IGD</a>
    <x-page-header title="Pendaftaran cepat IGD" subtitle="Data minimal dulu, pasien segera ditriase. Identitas lengkap dapat dilengkapi kemudian di Data Pasien." />

    <form method="POST" action="{{ route('igd.store') }}" class="grid gap-6 xl:grid-cols-3"
          x-data="{ mode: @js(old('mode', 'lama')), pasien: null, cara: @js(old('cara_datang', 'sendiri')), sarana: @js(old('sarana', '')), kasus: @js(old('jenis_kasus', 'non_trauma')) }">
        @csrf
        <input type="hidden" name="mode" :value="mode">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head">
                    <div class="card-title">Pasien</div>
                    <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                        <button type="button" @click="mode='lama'" :class="mode==='lama' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="rounded-lg px-3 py-1.5">Pasien lama</button>
                        <button type="button" @click="mode='baru'" :class="mode==='baru' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="rounded-lg px-3 py-1.5">Pasien baru / tanpa identitas</button>
                    </div>
                </div>
                <div class="card-body">
                    <div x-show="mode==='lama'">
                        <div x-show="!pasien" x-data="lookup('{{ route('lookup.pasien') }}')" class="relative">
                            <input x-model="q" @input.debounce.300ms="search" @click.outside="open=false" class="input" placeholder="Cari nama / No. RM / NIK / No. BPJS" autocomplete="off">
                            <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-72 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                <template x-for="p in items" :key="p.id">
                                    <button type="button" @click="pasien = p; open = false" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-brand-50">
                                        <span class="font-mono text-xs font-bold text-brand-700" x-text="p.no_rm"></span>
                                        <span class="min-w-0 flex-1 truncate text-sm font-semibold" x-text="p.nama + ' · ' + p.umur"></span>
                                    </button>
                                </template>
                                <div x-show="!items.length" class="px-3 py-3 text-sm text-slate-500">Tidak ditemukan — gunakan "Pasien baru".</div>
                            </div>
                        </div>
                        <template x-if="pasien">
                            <div class="flex items-center gap-3 rounded-xl bg-brand-50 p-3 ring-1 ring-brand-200">
                                <input type="hidden" name="pasien_id" :value="pasien.id">
                                <div class="min-w-0 flex-1"><div class="truncate font-bold" x-text="pasien.nama"></div><div class="text-xs text-slate-500" x-text="'RM ' + pasien.no_rm + ' · ' + pasien.umur"></div></div>
                                <button type="button" @click="pasien=null" class="btn btn-ghost btn-sm"><x-icon name="x" class="size-4" /></button>
                            </div>
                        </template>
                        @error('pasien_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div x-show="mode==='baru'" x-cloak class="grid gap-4 sm:grid-cols-2">
                        <x-field name="nama" label="Nama" placeholder="Bila tidak diketahui: Tn/Ny X, perkiraan umur" class="sm:col-span-2" />
                        <x-field name="jenis_kelamin" label="Jenis kelamin" type="select" :options="['' => '— Pilih —', 'L' => 'Laki-laki', 'P' => 'Perempuan']" />
                        <div class="grid grid-cols-2 gap-3" x-data="{ tgl: @js(old('tanggal_lahir')) }">
                            <div>
                                <x-field name="tanggal_lahir" label="Tanggal lahir" type="date" :max="today()->toDateString()" @input="tgl = $event.target.value" @change="tgl = $event.target.value" />
                                <p x-show="hitungUmur(tgl)" x-cloak class="mt-1 text-xs font-semibold text-brand-700">Umur <span x-text="hitungUmur(tgl)"></span></p>
                            </div>
                            <div x-show="!tgl"><x-field name="umur" label="atau perkiraan umur (th)" type="number" min="0" max="120" /></div>
                        </div>
                        <x-field name="nik" label="NIK" placeholder="Opsional" />
                        <x-field name="telepon" label="Telepon keluarga" placeholder="Opsional" />
                        <x-field name="alamat" label="Alamat" class="sm:col-span-2" placeholder="Opsional" />
                        {{-- Darurat: hanya mengingatkan, pendaftaran tidak ditahan --}}
                        <div id="pasien-mirip-igd" class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200 sm:col-span-2"
                             x-data="{ daftar: [], async cek() {
                                    const f = this.$root.closest('form'), isi = n => f.elements[n]?.value ?? '';
                                    const q = new URLSearchParams({ nik: isi('nik'), nama: isi('nama'), tanggal_lahir: isi('tanggal_lahir') });
                                    const r = await fetch(@js(route('pasien.mirip')) + '?' + q, { headers: { Accept: 'application/json' } });
                                    this.daftar = r.ok ? await r.json() : [];
                                } }"
                             x-init="let t; ['input', 'change'].forEach(e => $root.closest('form').addEventListener(e, () => { clearTimeout(t); t = setTimeout(() => cek(), 500) }))"
                             x-show="daftar.length" x-cloak>
                            <p class="font-bold">Pasien ini mungkin sudah terdaftar. Pilih data lama supaya riwayatnya tidak terpisah.</p>
                            <ul class="mt-2 space-y-1">
                                <template x-for="p in daftar" :key="p.id">
                                    <li class="flex flex-wrap items-center gap-2">
                                        <button type="button" class="btn btn-secondary btn-sm" @click="pasien = p; mode = 'lama'">Pakai data ini</button>
                                        <span x-text="p.nama + ' · RM ' + p.no_rm + ' · ' + (p.lahir ?? 'tanggal lahir belum diisi') + (p.alamat ? ' · ' + p.alamat : '')"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Kedatangan</div></div>
                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <x-field name="keluhan" label="Keluhan utama" type="textarea" rows="2" required class="sm:col-span-2" placeholder="mis. Sesak napas sejak 2 jam" />
                    <div>
                        <span class="label">Jenis kasus</span>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach(['non_trauma' => 'Non-trauma', 'trauma' => 'Trauma'] as $v => $l)
                                <label class="cursor-pointer rounded-xl py-2 text-center text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400">
                                    <input type="radio" name="jenis_kasus" value="{{ $v }}" x-model="kasus" class="sr-only">{{ $l }}</label>
                            @endforeach
                        </div>
                    </div>
                    <x-field name="cara_datang" label="Cara datang" type="select" :options="\App\Models\IgdTriase::CARA_DATANG" x-model="cara" />
                    <x-field name="sarana" label="Sarana transportasi" type="select" :options="['' => '— pilih —'] + collect(\App\Models\IgdTriase::SARANA)->map(fn ($v) => $v[0])->all()" x-model="sarana" />
                    <div x-show="sarana==='lain'" x-cloak><x-field name="sarana_ket" label="Sarana lain" placeholder="mis. becak, angkot" /></div>
                    <div x-show="kasus==='trauma'" x-cloak class="sm:col-span-2"><x-field name="mekanisme" label="Mekanisme cedera" placeholder="mis. KLL motor vs mobil, jatuh dari ketinggian 2 m" /></div>
                    <x-field name="pengantar" label="Pengantar / penanggung jawab" placeholder="Nama & hubungan" />
                    <div x-show="cara==='rujukan'" x-cloak><x-field name="rujukan_dari" label="Dirujuk dari" placeholder="Nama faskes perujuk" /></div>
                    <div x-show="cara==='rujukan'" x-cloak><x-field name="surat_rujukan" label="Membawa surat pengantar rujukan" type="select" :options="['' => '— pilih —', '1' => 'Ya', '0' => 'Tidak']" /></div>
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Penanganan</div></div>
                <div class="card-body space-y-4">
                    <x-field name="dokter_id" label="Dokter jaga" type="select" :options="$dokters->mapWithKeys(fn ($d) => [$d->id => $d->nama.' — '.$d->poli->nama])->prepend('— Pilih dokter —', '')->all()" :value="$dokterJaga" required />
                    <x-field name="penjamin_id" label="Cara bayar" type="select" :options="$penjamins->pluck('nama', 'id')->all()" :value="$penjamins->firstWhere('jenis', 'umum')?->id" required />
                    <p class="hint">Pasien gawat darurat dilayani lebih dulu; penjamin dapat diganti di kasir.</p>
                </div>
            </div>
            <button class="btn btn-primary w-full py-3"><x-icon name="check" class="size-4" /> Daftar &amp; lanjut triase</button>
        </div>
    </form>
</x-layouts.app>
