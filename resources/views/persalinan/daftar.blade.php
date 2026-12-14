<x-layouts.app title="Ibu datang — Persalinan">
    <a href="{{ route('persalinan.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Ruang bersalin</a>
    <x-page-header title="Pendaftaran ibu bersalin" subtitle="Tanpa jam praktek & kuota. Ibu langsung tercatat di kala I; identitas lengkap dapat dilengkapi di Data Pasien." />

    <form method="POST" action="{{ route('persalinan.store') }}" class="grid gap-6 xl:grid-cols-3"
          x-data="{ mode: @js(old('mode', 'lama')), pasien: null, cara: @js(old('cara_datang', 'sendiri')), hpht: @js(old('hpht')),
                    get hpl() { if (!this.hpht) return ''; const d = new Date(this.hpht); d.setDate(d.getDate() + 280); return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) },
                    get uk() { if (!this.hpht) return ''; const h = Math.floor((new Date() - new Date(this.hpht)) / 864e5); return h < 0 ? '' : Math.floor(h / 7) + ' minggu' + (h % 7 ? ' ' + h % 7 + ' hari' : '') } }">
        @csrf
        <input type="hidden" name="mode" :value="mode">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head">
                    <div class="card-title">Ibu</div>
                    <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                        <button type="button" @click="mode='lama'" :class="mode==='lama' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="rounded-lg px-3 py-1.5">Pasien lama</button>
                        <button type="button" @click="mode='baru'" :class="mode==='baru' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="rounded-lg px-3 py-1.5">Pasien baru</button>
                    </div>
                </div>
                <div class="card-body">
                    <div x-show="mode==='lama'">
                        <div x-show="!pasien" x-data="lookup('{{ route('lookup.pasien') }}')" class="relative">
                            <input x-model="q" @input.debounce.300ms="search" @click.outside="open=false" class="input" placeholder="Cari nama / No. RM / NIK / No. KK / No. BPJS" autocomplete="off">
                            <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-72 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                <template x-for="p in items.filter(i => i.jk === 'P')" :key="p.id">
                                    <button type="button" @click="pasien = p; open = false" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-brand-50">
                                        <span class="font-mono text-xs font-bold text-brand-700" x-text="p.no_rm"></span>
                                        <span class="min-w-0 flex-1 truncate text-sm font-semibold" x-text="p.nama + ' · ' + p.umur"></span>
                                    </button>
                                </template>
                                <div x-show="!items.filter(i => i.jk === 'P').length" class="px-3 py-3 text-sm text-slate-500">Tidak ditemukan — gunakan "Pasien baru".</div>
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
                        <x-field name="nama" label="Nama ibu" class="sm:col-span-2" />
                        <x-field name="tanggal_lahir" label="Tanggal lahir" type="dob" />
                        <x-field name="nik" label="NIK" placeholder="Opsional" maxlength="16" inputmode="numeric" />
                        <x-field name="no_kk" label="No. KK" placeholder="Opsional — dipakai juga untuk bayi" maxlength="16" inputmode="numeric" />
                        <x-field name="telepon" label="Telepon suami / keluarga" placeholder="Opsional" />
                        <x-field name="alamat" label="Alamat" class="sm:col-span-2" placeholder="Opsional" />
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Kehamilan & kedatangan</div></div>
                <div class="card-body grid gap-4 sm:grid-cols-3">
                    <x-field name="gravida" label="Gravida (hamil ke-)" type="number" min="1" max="20" :value="1" required />
                    <x-field name="para" label="Para (pernah melahirkan)" type="number" min="0" max="20" :value="0" required />
                    <x-field name="abortus" label="Abortus" type="number" min="0" max="20" :value="0" required />
                    <div>
                        <x-field name="hpht" label="HPHT" type="date" :max="today()->toDateString()" @input="hpht = $event.target.value" @change="hpht = $event.target.value" />
                        <p x-show="hpht" x-cloak class="mt-1 text-xs font-semibold text-brand-700">HPL <span x-text="hpl"></span> · UK <span x-text="uk"></span></p>
                    </div>
                    <div>
                        <span class="label">Ketuban</span>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach(['utuh' => 'Utuh', 'pecah' => 'Sudah pecah'] as $v => $l)
                                <label class="cursor-pointer rounded-xl py-2 text-center text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400">
                                    <input type="radio" name="ketuban" value="{{ $v }}" class="sr-only" @checked(old('ketuban', 'utuh') === $v)>{{ $l }}</label>
                            @endforeach
                        </div>
                    </div>
                    <x-field name="cara_datang" label="Cara datang" type="select" :options="\App\Models\Persalinan::CARA_DATANG" x-model="cara" />
                    <div x-show="cara==='rujukan'" x-cloak class="sm:col-span-3"><x-field name="rujukan_dari" label="Dirujuk dari" placeholder="Nama bidan / faskes perujuk" /></div>
                    <x-field name="keluhan" label="Keluhan" type="textarea" rows="2" required class="sm:col-span-3" placeholder="mis. Kenceng-kenceng teratur sejak pukul 03.00, keluar lendir darah" />
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Penanganan</div></div>
                <div class="card-body space-y-4">
                    <x-field name="dokter_id" label="Dokter penanggung jawab" type="select" :options="$dokters->mapWithKeys(fn ($d) => [$d->id => $d->nama.' — '.$d->poli->nama])->prepend('— Pilih dokter —', '')->all()" :value="$dokterJaga" required />
                    <x-field name="penjamin_id" label="Cara bayar" type="select" :options="$penjamins->pluck('nama', 'id')->all()" :value="$penjamins->firstWhere('jenis', 'umum')?->id" required />
                    <p class="hint">Persalinan normal dapat ditolong bidan; dokter penanggung jawab menerima notifikasi bila ada tanda bahaya.</p>
                </div>
            </div>
            <button class="btn btn-primary w-full py-3"><x-icon name="check" class="size-4" /> Daftar &amp; mulai partograf</button>
        </div>
    </form>
</x-layouts.app>
