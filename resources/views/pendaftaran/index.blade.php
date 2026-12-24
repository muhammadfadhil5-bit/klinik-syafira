<x-layouts.app title="Rawat Jalan" :hideErrors="true">
    <x-page-header title="Pendaftaran Rawat Jalan" subtitle="Cari peserta atau tambah peserta baru, lalu pilih poli tujuan.">
        <x-slot:actions><a href="{{ route('pasien.create', ['from' => 'pendaftaran']) }}" class="btn btn-primary"><x-icon name="user-plus" class="size-4" /> Peserta Baru</a></x-slot:actions>
    </x-page-header>

    {{-- Pencarian peserta + Panggilan Antrean Daftar (disamakan dengan DoctorTool) --}}
    <div class="mb-6 grid gap-6 xl:grid-cols-5">
        <form method="GET" action="{{ route('pendaftaran.index') }}" class="card xl:col-span-3">
            <div class="card-head"><div class="card-title">Pencarian peserta</div></div>
            <div class="card-body">
                <div class="grid gap-3 sm:grid-cols-4">
                    <select name="jenis" class="input">
                        @foreach(['jkn' => 'No JKN-KIS', 'rm' => 'No RM', 'nik' => 'NIK', 'hp' => 'No HP', 'karyawan' => 'No Karyawan', 'identitas' => 'No Identitas'] as $v => $l)
                            <option value="{{ $v }}" @selected(request('jenis', 'jkn') === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                    <input name="nomor" value="{{ request('nomor') }}" class="input sm:col-span-3" placeholder="Nomor" inputmode="numeric">
                    <input name="nama" value="{{ request('nama') }}" class="input sm:col-span-2" placeholder="Nama">
                    <input type="date" name="tgl_lahir" value="{{ request('tgl_lahir') }}" class="input sm:col-span-2" title="Tanggal lahir">
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button class="btn btn-primary btn-sm"><x-icon name="search" class="size-4" /> Cari</button>
                    <a href="{{ route('pendaftaran.index') }}" class="btn btn-secondary btn-sm">Batal</a>
                    <a href="{{ route('pasien.create', ['from' => 'pendaftaran']) }}" class="btn btn-secondary btn-sm ml-auto"><x-icon name="user-plus" class="size-4" /> Peserta Baru</a>
                </div>
                @if($hasilCari !== null)
                    <div class="mt-4 overflow-x-auto">
                        <table class="table text-xs">
                            <thead><tr><th>Nama</th><th>RK #</th><th>RM #</th><th>Jen.</th><th>Tgl. Lahir</th><th>Alamat</th><th>No JKN-KIS</th><th>No. HP</th><th>Prolanis</th><th>PRB</th><th>P. Menular</th><th></th></tr></thead>
                            <tbody>
                            @forelse($hasilCari as $c)
                                <tr>
                                    <td class="font-semibold">{{ $c->nama }}</td>
                                    <td>{{ $c->rk_no ?: '-' }}</td>
                                    <td class="font-mono">{{ $c->no_rm }}</td>
                                    <td>{{ $c->jenis_kelamin }}</td>
                                    <td>{{ $c->tanggal_lahir?->format('d/m/Y') ?? '-' }}</td>
                                    <td class="max-w-40 truncate">{{ $c->alamat ?: '-' }}</td>
                                    <td class="font-mono">{{ $c->no_kartu ?: '-' }}</td>
                                    <td>{{ $c->telepon ?: '-' }}</td>
                                    <td>{{ implode(', ', $c->prolanis ?? []) ?: '-' }}</td>
                                    <td>{{ implode(', ', $c->prb ?? []) ?: '-' }}</td>
                                    <td>{{ implode(', ', $c->penyakit_menular ?? []) ?: '-' }}</td>
                                    <td class="whitespace-nowrap text-right">
                                        <a href="{{ route('pendaftaran.index', ['pasien_id' => $c->id]) }}" class="btn btn-primary btn-sm">Pilih</a>
                                        <a href="{{ route('pasien.edit', [$c, 'from' => 'pendaftaran']) }}" class="btn btn-ghost btn-sm" title="Ubah kepesertaan"><x-icon name="edit" class="size-4" /></a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="12"><x-empty icon="users" text="Peserta tidak ditemukan." /></td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </form>

        <div class="card xl:col-span-2">
            <div class="card-head"><div class="card-title">Panggilan Antrean Daftar</div></div>
            <div class="card-body">
                <p class="text-sm text-slate-600">Antrean Panggil: <b class="font-mono text-slate-800">{{ $panggilan['sekarang'] ?? '-' }}</b>, Sisa Antrean: <b class="text-slate-800">{{ $panggilan['sisa'] }}</b></p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('pendaftaran.panggil-ulang') }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="megaphone" class="size-4" /> Panggil</button></form>
                    <form method="POST" action="{{ route('pendaftaran.panggil') }}">@csrf<button class="btn btn-primary btn-sm">Panggil Berikutnya</button></form>
                </div>
                <p class="mt-3 text-xs text-slate-400">Dipakai untuk pasien yang daftar duluan (booking online, booking petugas, Mobile JKN) dan menunggu check-in di loket.</p>
            </div>
        </div>
    </div>

    @php
        $urlTutup = route('pendaftaran.index', request()->except(['pasien_id', 'checkin']));
    @endphp
    @if($checkin)
        <x-modal :close-url="$urlTutup" label="Check-in Booking">
            @include('pendaftaran.checkin', ['k' => $checkin, 'urlTutup' => $urlTutup])
        </x-modal>
    @elseif($pasien)
        <x-modal :close-url="$urlTutup" label="Pendaftaran Pasien">
                <form method="POST" action="{{ route('pendaftaran.store') }}" class="card"
                      x-data="{
                        pasien: @js($pasien ? ['id' => $pasien->id, 'no_rm' => $pasien->no_rm, 'nama' => $pasien->nama, 'jk' => $pasien->jenis_kelamin, 'umur' => $pasien->umur, 'umur_tahun' => $pasien->tanggal_lahir?->age, 'perlu_dilengkapi' => $pasien->perluDilengkapi(), 'alamat' => $pasien->alamat, 'penjamin_id' => $pasien->penjamin_id, 'penjamin' => $pasien->penjamin?->nama, 'no_kartu' => $pasien->no_kartu] : null),
                        poli: '{{ old('poli_id') }}', dokter: '{{ old('dokter_id') }}', penjamin: '{{ old('penjamin_id', $pasien?->penjamin_id) }}',
                        dokters: @js($dokters->map(fn ($d) => ['id' => $d->id, 'nama' => $d->nama, 'poli_id' => $d->poli_id, 'hari' => $d->hariPraktik(), 'tambahan' => $tanggalTambahan[$d->id] ?? [], 'ket' => $jadwalHariIni[$d->id]['ket'] ?? null, 'hadir' => $jadwalHariIni[$d->id]['hadir'] ?? true, 'ganti' => $jadwalHariIni[$d->id]['pengganti'] ?? null])),
                        get dokterDipilih() { return this.dokters.find(d => d.id == this.dokter) },
                        praktik(d) { return d.hari === null || d.hari.includes(new Date(this.tanggal + 'T00:00').getDay()) || d.tambahan.includes(this.tanggal) },
                        get dokterPoli() { return this.dokters.filter(d => d.poli_id == this.poli && this.praktik(d)) },
                        kartu: @js($pasien?->kartuBpjs()),
                        bpjsIds: @js($penjamins->where('jenis', 'bpjs')->pluck('id')->values()),
                        get isBpjs() { return this.bpjsIds.includes(Number(this.penjamin)) },
                        skriningDiisi: {{ old('skrining_visual') ? 'true' : 'false' }},
                        visualGawat: {{ old('skrining_visual') == 3 ? 'true' : 'false' }},
                        tanggal: @js(old('tanggal', today()->toDateString())),
                        get booking() { return this.tanggal > @js(today()->toDateString()) },
                      }"
                      x-init="$watch('poli', () => { dokter = dokterPoli.length === 1 ? dokterPoli[0].id : '' });
                              $watch('tanggal', () => { if (! dokterPoli.some(d => d.id == dokter)) { dokter = dokterPoli.length === 1 ? dokterPoli[0].id : '' } })">
                    @csrf
                    <div class="card-head"><div class="card-title" x-text="booking ? 'Booking pendaftaran' : 'Form pendaftaran'"></div><div class="flex items-center gap-2"><span class="text-xs text-slate-400">{{ now()->translatedFormat('d M Y') }}</span><button type="button" @click="tutup()" class="btn btn-ghost btn-sm" title="Tutup"><x-icon name="x" class="size-4" /></button></div></div>
                    <div class="card-body space-y-4">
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
                                <button type="button" @click="tutup()" class="btn btn-ghost btn-sm" title="Tutup"><x-icon name="x" class="size-4" /></button>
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
                                <option value="" x-text="! poli ? '— pilih poli dahulu —' : (dokterPoli.length ? '— pilih dokter —' : 'Tidak ada dokter yang praktik pada tanggal ini')"></option>
                                <template x-for="d in dokterPoli" :key="d.id"><option :value="d.id" x-text="d.nama + (!booking && d.ket ? ' (' + d.ket + ')' : '')" :selected="d.id == dokter"></option></template>
                            </select>
                            <p x-show="!booking && dokterDipilih?.ket" x-cloak class="mt-1 rounded-lg px-2 py-1 text-xs font-medium" :class="dokterDipilih?.hadir ? 'bg-sky-50 text-sky-800' : 'bg-amber-50 text-amber-800'" x-text="'Hari ini: ' + (dokterDipilih?.ket ?? '') + (dokterDipilih && !dokterDipilih.hadir ? (dokterDipilih.ganti ? '. Pasien otomatis didaftarkan ke dokter pengganti.' : '. Pilih dokter lain.') : '')"></p>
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
                                <span class="text-emerald-900">No. kartu BPJS: <b class="font-mono" x-text="kartu || 'belum diisi'"></b></span>
                            </div>
                            <x-bpjs-cek pasien-id="pasien?.id" auto="isBpjs && pasien" on-result="if (r.noKartu) kartu = r.noKartu" compact />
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
        </x-modal>
    @endif

    {{-- Daftar kunjungan (lebar penuh) --}}
        <div class="card">
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <input type="date" name="tanggal" value="{{ request('tanggal', date('Y-m-d')) }}" class="input w-auto" onchange="this.form.submit()">
            <select name="poli_id" class="input w-auto" onchange="this.form.submit()"><option value="">Semua poli</option>@foreach($polis as $p)<option value="{{ $p->id }}" @selected(request('poli_id')==$p->id)>{{ $p->nama }}</option>@endforeach</select>
            <input name="q" value="{{ request('q') }}" class="input min-w-40 flex-1" placeholder="Cari pasien / kode booking…">
            <span class="ml-auto text-sm text-slate-500"><b class="text-slate-800">{{ $kunjungans->where('status', '!=', 'batal')->count() }}</b> pendaftar · belum UP P-Care: <b class="text-slate-800">{{ $belumUpPcare }}</b></span>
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
                            @if($k->pasien->kepesertaanBelumLengkap())<a href="{{ route('pasien.edit', [$k->pasien, 'from' => 'pendaftaran', 'checkin' => $k->id]) }}" class="mt-1 inline-flex items-center gap-1 text-xs font-semibold italic text-sky-600 hover:underline" title="Lengkapi kepesertaan">*Pasien Baru <x-icon name="edit" class="size-3" /></a>@endif
                            <x-skrining-penanda :skrining="$k->skrining" class="mt-1" />
                            @if($k->pasien->prolanis || $k->pasien->prb || $k->pasien->penyakit_menular)
                                <div class="mt-1 flex flex-wrap gap-1">
                                    @foreach(($k->pasien->prolanis ?? []) as $t)<x-badge color="emerald">Prolanis {{ $t }}</x-badge>@endforeach
                                    @foreach(($k->pasien->prb ?? []) as $t)<x-badge color="amber">PRB {{ $t }}</x-badge>@endforeach
                                    @foreach(($k->pasien->penyakit_menular ?? []) as $t)<x-badge color="rose">{{ $t }}</x-badge>@endforeach
                                </div>
                            @endif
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
</x-layouts.app>
