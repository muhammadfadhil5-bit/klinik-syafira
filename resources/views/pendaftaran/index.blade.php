<x-layouts.app title="Rawat Jalan" :hideErrors="true">
    <x-page-header title="Pendaftaran Rawat Jalan" subtitle="Cari pasien lama atau registrasi pasien baru, lalu pilih poli tujuan." />

    <div class="grid gap-6 xl:grid-cols-5">
        {{-- Form pendaftaran --}}
        <div class="xl:col-span-2">
            @if($checkin)
                @include('pendaftaran.checkin', ['k' => $checkin])
            @else
            <form method="POST" action="{{ route('pendaftaran.store') }}" class="card sticky top-24"
                  x-data="{
                    pasien: @js($pasien ? ['id' => $pasien->id, 'no_rm' => $pasien->no_rm, 'nama' => $pasien->nama, 'jk' => $pasien->jenis_kelamin, 'umur' => $pasien->umur, 'umur_tahun' => $pasien->tanggal_lahir?->age, 'perlu_dilengkapi' => $pasien->perluDilengkapi(), 'alamat' => $pasien->alamat, 'penjamin_id' => $pasien->penjamin_id, 'penjamin' => $pasien->penjamin?->nama, 'no_kartu' => $pasien->no_kartu] : null),
                    poli: '{{ old('poli_id') }}', dokter: '{{ old('dokter_id') }}', penjamin: '{{ old('penjamin_id', $pasien?->penjamin_id) }}',
                    dokters: @js($dokters->map(fn ($d) => ['id' => $d->id, 'nama' => $d->nama, 'poli_id' => $d->poli_id])),
                    get dokterPoli() { return this.dokters.filter(d => d.poli_id == this.poli) },
                    pilih(p) { this.pasien = p; this.penjamin = p.penjamin_id; },
                    bpjsIds: @js($penjamins->where('jenis', 'bpjs')->pluck('id')->values()),
                    get isBpjs() { return this.bpjsIds.includes(Number(this.penjamin)) },
                    skriningDiisi: {{ old('skrining_visual') ? 'true' : 'false' }},
                    visualGawat: {{ old('skrining_visual') == 3 ? 'true' : 'false' }},
                    tanggal: @js(old('tanggal', today()->toDateString())),
                    get booking() { return this.tanggal > @js(today()->toDateString()) },
                  }"
                  x-init="$watch('poli', () => { dokter = dokterPoli.length === 1 ? dokterPoli[0].id : '' })">
                @csrf
                <div class="card-head"><div class="card-title" x-text="booking ? 'Booking pendaftaran' : 'Form pendaftaran'"></div><span class="text-xs text-slate-400">{{ now()->translatedFormat('d M Y') }}</span></div>
                <div class="card-body space-y-4">
                    {{-- Cari pasien --}}
                    <div x-show="!pasien" x-data="lookup('{{ route('lookup.pasien') }}')" class="relative">
                        <label class="label">Cari pasien</label>
                        <div class="relative">
                            <x-icon name="search" class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                            <input x-model="q" @input.debounce.300ms="search" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                                   @keydown.enter.prevent="items[active] && pilih(items[active])" @click.outside="open=false"
                                   class="input pl-9" placeholder="Nama / No. RM / NIK / No. BPJS" autocomplete="off">
                        </div>
                        <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-72 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                            <template x-for="(p, i) in items" :key="p.id">
                                <button type="button" @click="pilih(p)" :class="i === active && 'bg-brand-50'" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-brand-50">
                                    <span class="font-mono text-xs font-bold text-brand-700" x-text="p.no_rm"></span>
                                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold" x-text="p.nama"></span><span class="block truncate text-xs text-slate-400" x-text="p.jk + ' · ' + p.umur + ' · ' + (p.alamat || '')"></span><span x-show="p.perlu_dilengkapi" class="text-xs font-semibold text-amber-700">Data lama, perlu dilengkapi</span></span>
                                </button>
                            </template>
                            <div x-show="!items.length" class="px-3 py-3 text-sm text-slate-500">Tidak ditemukan.</div>
                        </div>
                        <a href="{{ route('pasien.create', ['from' => 'pendaftaran']) }}" class="mt-3 flex items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-200 py-3 text-sm font-semibold text-slate-500 hover:border-brand-300 hover:text-brand-700">
                            <x-icon name="user-plus" class="size-4" /> Registrasi pasien baru
                        </a>
                    </div>

                    @error('pasien_id')<p class="error">{{ $message }}</p>@enderror

                    <template x-if="pasien">
                        <div class="flex items-center gap-3 rounded-xl bg-brand-50 p-3 ring-1 ring-brand-200">
                            <input type="hidden" name="pasien_id" :value="pasien.id">
                            <span class="grid size-10 place-items-center rounded-xl bg-white font-bold text-brand-700" x-text="pasien.jk"></span>
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-bold text-slate-800" x-text="pasien.nama"></div>
                                <div class="text-xs text-slate-500"><span class="font-mono" x-text="'RM ' + pasien.no_rm"></span> · <span x-text="pasien.umur"></span></div>
                                <a x-show="pasien.perlu_dilengkapi" :href="'{{ url('pasien') }}/' + pasien.id + '/edit'" class="text-xs font-semibold text-amber-700 underline">Data lama, perlu dilengkapi. Klik untuk mengisi.</a>
                            </div>
                            <button type="button" @click="pasien=null" class="btn btn-ghost btn-sm" title="Ganti pasien"><x-icon name="x" class="size-4" /></button>
                        </div>
                    </template>

                    <div>
                        <span class="label">Poli tujuan <span class="text-rose-500">*</span></span>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach($polis as $p)
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm ring-1 ring-slate-200 transition has-checked:bg-{{ $p->warna }}-50 has-checked:ring-2 has-checked:ring-{{ $p->warna }}-400">
                                    <input type="radio" name="poli_id" value="{{ $p->id }}" x-model="poli" class="sr-only">
                                    <span class="grid size-7 place-items-center rounded-lg bg-{{ $p->warna }}-100 text-xs font-extrabold text-{{ $p->warna }}-700">{{ $p->kode }}</span>
                                    <span class="font-semibold">{{ $p->nama }}@if($p->eksekutif)<span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-amber-800">Eksekutif</span>@endif</span>
                                </label>
                            @endforeach
                        </div>
                        @error('poli_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label">Dokter <span class="text-rose-500">*</span></label>
                        <select name="dokter_id" x-model="dokter" class="input" :disabled="!poli">
                            <option value="">— pilih poli dahulu —</option>
                            <template x-for="d in dokterPoli" :key="d.id"><option :value="d.id" x-text="d.nama" :selected="d.id == dokter"></option></template>
                        </select>
                        @error('dokter_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label">Cara bayar <span class="text-rose-500">*</span></label>
                        <select name="penjamin_id" x-model="penjamin" class="input">
                            @foreach($penjamins as $pj)<option value="{{ $pj->id }}">{{ $pj->nama }}</option>@endforeach
                        </select>
                    </div>
                    <div x-show="isBpjs && pasien" x-cloak class="rounded-xl bg-emerald-50/60 p-3 ring-1 ring-emerald-100">
                        <div class="mb-2 flex items-center justify-between gap-2 text-xs">
                            <span class="text-emerald-900">No. kartu BPJS: <b class="font-mono" x-text="pasien?.no_kartu || 'belum diisi'"></b></span>
                        </div>
                        <x-bpjs-cek model="pasien?.no_kartu" compact />
                        <p class="mt-2 text-[11px] text-emerald-800/80">Pendaftaran akan otomatis dikirim ke PCare saat disimpan.</p>
                    </div>
                    <x-field name="keluhan" label="Keluhan utama" type="textarea" rows="2" placeholder="mis. demam 3 hari, batuk" />
                    <div>
                        <x-field name="tanggal" label="Tanggal kunjungan" type="date" x-model="tanggal" :min="today()->toDateString()" :max="today()->addDays($maksBooking)->toDateString()" />
                        <p x-show="booking" x-cloak class="mt-1 rounded-lg bg-indigo-50 px-3 py-2 text-xs text-indigo-800">Booking: nomor antrean diberikan sekarang, skrining diisi saat pasien check-in di loket pada hari kunjungan.</p>
                    </div>

                    <div x-show="!booking">@include('pendaftaran.skrining')</div>
                </div>
                <div class="border-t border-slate-100 p-5">
                    <button class="btn btn-primary w-full py-3" :disabled="!pasien || !poli || !dokter || (!booking && !skriningDiisi)"><x-icon name="ticket" class="size-4" /> <span x-text="booking ? 'Booking & Cetak Bukti' : 'Daftar & Cetak Antrean'"></span></button>
                </div>
            </form>
            @endif
        </div>

        {{-- Daftar kunjungan --}}
        <div class="card xl:col-span-3">
            <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
                <input type="date" name="tanggal" value="{{ request('tanggal', date('Y-m-d')) }}" class="input w-auto" onchange="this.form.submit()">
                <select name="poli_id" class="input w-auto" onchange="this.form.submit()"><option value="">Semua poli</option>@foreach($polis as $p)<option value="{{ $p->id }}" @selected(request('poli_id')==$p->id)>{{ $p->nama }}</option>@endforeach</select>
                <input name="q" value="{{ request('q') }}" class="input min-w-40 flex-1" placeholder="Cari pasien / kode booking…">
                <span class="ml-auto text-sm text-slate-500"><b class="text-slate-800">{{ $kunjungans->where('status', '!=', 'batal')->count() }}</b> pendaftar</span>
            </form>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>No.</th><th>Pasien</th><th>Poli / Dokter</th><th>Bayar</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($kunjungans as $k)
                        <tr @class(['opacity-50' => $k->status === 'batal'])>
                            <td><span class="rounded-lg bg-{{ $k->poli->warna }}-50 px-2 py-1 font-mono text-sm font-extrabold text-{{ $k->poli->warna }}-700">{{ $k->kode_antrian }}</span></td>
                            <td>
                                <a href="{{ route('pasien.show', $k->pasien) }}" class="font-semibold text-slate-800 hover:text-brand-700">{{ $k->pasien->nama }}</a>
                                <div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }} · <span @class(['text-sky-600 font-semibold' => $k->jenis === 'baru'])>{{ ucfirst($k->jenis) }}</span>@if($k->sumber === 'mobile_jkn') · <span class="font-semibold text-emerald-600">📱 Mobile JKN</span>@elseif($k->kode_booking) · <span class="font-semibold text-indigo-600">Booking {{ $k->sumber === 'online' ? 'online' : 'petugas' }} <span class="font-mono">{{ $k->kode_booking }}</span></span>@endif</div>
                                <x-skrining-penanda :skrining="$k->skrining" class="mt-1" />
                                @if($k->pasien->perluDilengkapi())<a href="{{ route('pasien.show', $k->pasien) }}" class="mt-1 block"><x-badge color="amber">Data lama, perlu dilengkapi</x-badge></a>@endif
                            </td>
                            <td><div>{{ $k->poli->nama }}</div><div class="text-xs text-slate-400">{{ $k->dokter->nama }}</div></td>
                            <td class="text-xs">{{ $k->penjamin->nama }}
                                @if($k->bpjs_status)
                                    @php [$bl, $bc] = \App\Models\Kunjungan::BPJS_STATUS[$k->bpjs_status] ?? [$k->bpjs_status, 'slate']; @endphp
                                    <div class="mt-1"><x-badge :color="$bc" :title="$k->bpjs_error">PCare: {{ $bl }}@if($k->bpjs_no_urut) · {{ $k->bpjs_no_urut }}@endif</x-badge></div>
                                @endif
                            </td>
                            <td><x-status :k="$k" /></td>
                            <td class="text-right">
                                <div class="flex justify-end gap-1">
                                    <a href="{{ route('pendaftaran.tiket', $k) }}" target="_blank" class="btn btn-ghost btn-sm" title="Cetak tiket"><x-icon name="printer" class="size-4" /></a>
                                    @if($k->isBooking() && $k->tanggal->isToday())
                                        <a href="{{ route('pendaftaran.index', ['checkin' => $k->id]) }}" class="btn btn-primary btn-sm">Check-in</a>
                                    @endif
                                    @if(in_array($k->status, ['booking', 'menunggu', 'dipanggil']))
                                        <form method="POST" action="{{ route('pendaftaran.batal', $k) }}" onsubmit="return confirm('Batalkan kunjungan {{ $k->pasien->nama }}?')">@csrf @method('PATCH')
                                            <button class="btn btn-ghost btn-sm text-rose-600" title="Batalkan"><x-icon name="x" class="size-4" /></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="ticket" text="Belum ada pendaftaran pada tanggal ini." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.app>
