<x-layouts.app title="Pemeriksaan {{ $kunjungan->pasien->nama }}">
    @php
        $pm = $kunjungan->pemeriksaan;
        $p = $kunjungan->pasien;
        $init = [
            'diagnosa' => old('diagnosa') ? collect(old('diagnosa'))->map(function ($d) { $i = \App\Models\Icd10::find($d['icd10_id']); return $d + ['kode' => $i?->kode, 'nama' => $i?->nama]; })->values()
                : $kunjungan->diagnosas->map(fn ($d) => ['icd10_id' => $d->icd10_id, 'kode' => $d->icd10->kode, 'nama' => $d->icd10->nama, 'jenis' => $d->jenis])->values(),
            'tindakan' => old('tindakan') ? collect(old('tindakan'))->map(function ($t) { $x = \App\Models\Tindakan::find($t['tindakan_id']); return $t + ['nama' => $x?->nama, 'tarif' => (float) $x?->tarif]; })->values()
                : $kunjungan->tindakans->map(fn ($t) => ['tindakan_id' => $t->tindakan_id, 'nama' => $t->tindakan->nama, 'tarif' => (float) $t->tarif, 'qty' => $t->qty])->values(),
            'resep' => old('resep') ? collect(old('resep'))->map(function ($r) { $o = \App\Models\Obat::find($r['obat_id']); return $r + ['nama' => $o?->nama, 'satuan' => $o?->satuan, 'stok' => $o?->stok, 'harga' => (float) $o?->harga_jual]; })->values()
                : ($kunjungan->resep?->items->map(fn ($r) => ['obat_id' => $r->obat_id, 'nama' => $r->obat->nama, 'satuan' => $r->obat->satuan, 'stok' => $r->obat->stok, 'harga' => (float) $r->harga, 'qty' => $r->qty, 'aturan_pakai' => $r->aturan_pakai])->values() ?? []),
        ];
        $terkunci = (bool) $kunjungan->pembayaran || (bool) $pm?->isFinal();
        $konsul = (float) $kunjungan->dokter->tarif_konsul;
        $pakaiOdonto = $kunjungan->poli->odontogram && \App\Models\Outlet::aktif()->punyaLayanan('gigi');
        $pakaiFarmasi = \App\Models\Outlet::aktif()->punyaLayanan('farmasi');
        $odontoData = $kunjungan->odontogram?->data ?? $odontoSebelumnya?->data ?? [];
        if (old('odontogram')) $odontoData = \App\Models\Odontogram::bersihkan(old('odontogram'));
        $tabs = ['soap' => ['Anamnesa & Fisik', 'heart'], 'asesmen' => ['Asesmen Awal', 'clipboard']]
            + ($pakaiOdonto ? ['odonto' => ['Odontogram', 'cross']] : [])
            + ($imunisasi ? ['imun' => ['Imunisasi', 'syringe']] : [])
            + ['dx' => ['Diagnosa & Tindakan', 'clipboard']]
            + ($penunjang->isNotEmpty() ? ['pj' => [$penunjang->keys()->map(fn ($j) => $j === 'lab' ? 'Lab' : 'Radiologi')->implode(' & '), 'activity']] : [])
            + ($pakaiFarmasi ? ['rx' => ['Resep Obat', 'pill']] : []);
        $imunInit = $imunisasi ? (old('imunisasi') ? array_values(old('imunisasi')) : $kunjungan->imunisasis->map(fn ($i) => [
            'vaksin_id' => $i->vaksin_id, 'dosis_ke' => $i->dosis_ke, 'program' => $i->program, 'no_batch' => $i->no_batch,
            'kedaluwarsa' => $i->kedaluwarsa?->format('Y-m-d'), 'rute' => $i->rute, 'lokasi' => $i->lokasi, 'catatan' => $i->catatan,
        ])->values()->all()) : [];
        $errTab = collect($errors->keys())->first(fn ($k) => str_starts_with($k, 'imunisasi')) ? 'imun' : null;
    @endphp

    <a href="{{ route('pemeriksaan.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Daftar pasien</a>

    <div class="card mb-6 flex flex-wrap items-center gap-5 p-5">
        <span class="rounded-2xl bg-{{ $kunjungan->poli->warna }}-50 px-4 py-3 font-mono text-2xl font-black text-{{ $kunjungan->poli->warna }}-700">{{ $kunjungan->kode_antrian }}</span>
        <div class="min-w-48 flex-1">
            <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-extrabold text-slate-800">{{ $p->nama }}</h1><x-status :k="$kunjungan" /></div>
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                <span>RM <b class="font-mono text-slate-700">{{ $p->no_rm }}</b></span>
                <span>{{ $p->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ $p->umur }}</span>
                <span>Gol. darah {{ $p->golongan_darah ?: '-' }}{{ $p->golongan_darah ? $p->rhesus : '' }}</span>
                <span>{{ $kunjungan->penjamin->nama }}</span>
                <span>{{ $kunjungan->poli->nama }} · {{ $kunjungan->dokter->nama }}</span>
            </div>
        </div>
        @if($p->alergi_lengkap)<div class="flex items-center gap-2 rounded-xl bg-rose-50 px-4 py-2.5 text-sm font-semibold text-rose-700 ring-1 ring-rose-200"><x-icon name="alert" class="size-4" /> Alergi: {{ $p->alergi_lengkap }}</div>@endif
        @if(\App\Models\Outlet::aktif()->modul('satusehat') && auth()->user()->hasRole('perawat', 'bidan', 'dokter'))
            <a href="{{ route('ssrme.index', [$p, 'kunjungan' => $kunjungan->id]) }}" class="btn btn-secondary" title="SATUSEHAT Rekam Medis: riwayat pasien dari seluruh fasyankes (perlu persetujuan pasien)"><x-icon name="shield" class="size-4" /> RME Nasional</a>
        @endif
    </div>

    @if($s = $kunjungan->skrining)
        @include('pemeriksaan.skrining', ['s' => $s])
    @endif
    @if($kunjungan->poli->igd && $kunjungan->triase)
        @include('igd._ringkas', ['t' => $kunjungan->triase, 'kunjungan' => $kunjungan])
    @endif
    @if($kunjungan->poli->vk && $kunjungan->persalinan)
        @include('persalinan._ringkas', ['p' => $kunjungan->persalinan])
    @endif

    @if($terkunci)
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
            <span>@if($pm?->isFinal())Rekam medis sudah difinalisasi {{ $pm->final_at->translatedFormat('d M Y H:i') }}. Koreksi dilakukan melalui addendum.@else Kunjungan ini sudah dibayar. Data pemeriksaan hanya dapat dilihat.@endif</span>
            <a href="{{ route('rekam-medis.show', $kunjungan) }}" class="btn btn-secondary btn-sm"><x-icon name="file" class="size-4" /> Resume &amp; addendum</a>
        </div>
    @endif

    @php
        $lihatSaja = auth()->user()->hanyaLihatPemeriksaan();
        $bukanDokter = $lihatSaja || auth()->user()->pemeriksaanSebatasObjektif();
    @endphp
    @if($bukanDokter && ! $terkunci)
        <div class="mb-6 rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-800 ring-1 ring-sky-200">
            {{ $lihatSaja ? 'Anda hanya dapat melihat. Isian medis dilakukan oleh tenaga kesehatan.' : 'Perawat mengisi tanda vital, asesmen awal, S, dan O. Bagian lain diisi oleh dokter.' }}
        </div>
    @endif

    <form method="POST" action="{{ route('pemeriksaan.update', $kunjungan) }}"
          x-data="{
            tab: '{{ $errTab ?? ($errors->has('asesmen_awal') ? 'asesmen' : ($errors->has('diagnosa') ? 'dx' : ($errors->has('resep') ? 'rx' : ($errors->has('penunjang') ? 'pj' : 'soap')))) }}', ...@js($init),
            addDx(d) { if (!this.diagnosa.find(x => x.icd10_id == d.id)) this.diagnosa.push({ icd10_id: d.id, kode: d.kode, nama: d.nama, jenis: this.diagnosa.length ? 'sekunder' : 'primer' }) },
            addTx(t) { const e = this.tindakan.find(x => x.tindakan_id == t.id); e ? e.qty++ : this.tindakan.push({ tindakan_id: t.id, nama: t.nama, tarif: +t.tarif, qty: 1 }) },
            addRx(o) { if (!this.resep.find(x => x.obat_id == o.id)) this.resep.push({ obat_id: o.id, nama: o.nama, satuan: o.satuan, stok: o.stok, harga: +o.harga_jual, qty: 10, aturan_pakai: '3 x 1 sesudah makan' }) },
            get totalTx() { return this.tindakan.reduce((s, t) => s + t.tarif * t.qty, 0) },
            get totalRx() { return this.resep.reduce((s, r) => s + r.harga * r.qty, 0) },
            bb: @js(old('berat_badan', $pm?->berat_badan)), tb: @js(old('tinggi_badan', $pm?->tinggi_badan)),
            get imt() { return this.bb && this.tb ? (this.bb / ((this.tb/100) ** 2)).toFixed(1) : '-' },
            tl: @js(old('tindak_lanjut', $pm?->tindak_lanjut ?? 'pulang')),
          }">
        @csrf @method('PUT')
        <fieldset @disabled($terkunci) class="grid gap-6 xl:grid-cols-3">
            <div class="space-y-6 xl:col-span-2">
                <div class="flex gap-1 rounded-2xl bg-white p-1.5 ring-1 ring-slate-200/70">
                    @foreach($tabs as $t => [$l, $i])
                        <button type="button" @click="tab='{{ $t }}'" :class="tab==='{{ $t }}' ? 'bg-brand-600 text-white shadow' : 'text-slate-600 hover:bg-slate-100'" class="flex flex-1 items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold transition">
                            <x-icon :name="$i" class="size-4" /> <span class="hidden sm:inline">{{ $l }}</span>
                            @if($t === 'dx')<span x-show="diagnosa.length" class="rounded-full bg-black/10 px-1.5 text-xs" x-text="diagnosa.length"></span>@endif
                            @if($t === 'rx')<span x-show="resep.length" class="rounded-full bg-black/10 px-1.5 text-xs" x-text="resep.length"></span>@endif
                        </button>
                    @endforeach
                </div>

                {{-- Asesmen awal terstruktur --}}
                <fieldset class="contents" @disabled($lihatSaja)>
                <div x-show="tab==='asesmen'" x-cloak>
                    @include('pemeriksaan.asesmen', ['asesmen' => $kunjungan->asesmenAwal])
                </div>
                </fieldset>

                {{-- SOAP --}}
                <fieldset class="contents" @disabled($lihatSaja)>
                <div x-show="tab==='soap'" class="space-y-6">
                    <div class="card">
                        <div class="card-head"><div class="card-title">Tanda vital</div><span class="text-xs text-slate-400">IMT: <b class="text-slate-700" x-text="imt"></b></span></div>
                        <div class="card-body grid grid-cols-2 gap-4 md:grid-cols-4">
                            <x-field name="tekanan_darah" label="Tekanan darah" :value="$pm?->tekanan_darah" placeholder="120/80" hint="mmHg" />
                            <x-field name="nadi" label="Nadi" type="number" :value="$pm?->nadi" hint="x/menit" />
                            <x-field name="suhu" label="Suhu" type="number" step="0.1" :value="$pm?->suhu" hint="°C" />
                            <x-field name="respirasi" label="Respirasi" type="number" :value="$pm?->respirasi" hint="x/menit" />
                            <x-field name="spo2" label="SpO₂" type="number" :value="$pm?->spo2" hint="%" />
                            <div><label class="label">Berat badan</label><input type="number" step="0.1" name="berat_badan" x-model="bb" class="input"><p class="hint">kg</p>@error('berat_badan')<p class="error">{{ $message }}</p>@enderror</div>
                            <div><label class="label">Tinggi badan</label><input type="number" step="0.1" name="tinggi_badan" x-model="tb" class="input"><p class="hint">cm</p>@error('tinggi_badan')<p class="error">{{ $message }}</p>@enderror</div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-head"><div class="card-title">Catatan SOAP</div></div>
                        <div class="card-body grid gap-4 md:grid-cols-2">
                            {{-- Keluhan utama berkode SNOMED CT untuk SATUSEHAT (opsional) --}}
                            <div class="md:col-span-2" x-data="{ cari: '' }">
                                <label class="label" for="keluhan_snomed">Keluhan utama (SNOMED CT, untuk SATUSEHAT)</label>
                                <div class="grid gap-2 md:grid-cols-2">
                                    <input type="search" class="input" x-model="cari" placeholder="Cari, mis. demam atau fever" aria-label="Cari keluhan utama">
                                    <select id="keluhan_snomed" name="keluhan_snomed" class="input">
                                        <option value="">— tidak diisi —</option>
                                        @foreach(collect(config('snomed_keluhan'))->sortBy(fn ($v) => mb_strtolower($v[1] ?: $v[0])) as $kode => [$nama, $arti])
                                            <option value="{{ $kode }}" @selected((string) old('keluhan_snomed', $pm?->keluhan_snomed) === (string) $kode)
                                                :hidden="cari && ! {{ Js::from(mb_strtolower($arti.' '.$nama)) }}.includes(cari.toLowerCase())">{{ $arti ?: $nama }} ({{ $nama }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                @error('keluhan_snomed')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <x-field name="subjektif" label="S — Subjektif (anamnesa)" type="textarea" rows="4" :value="$pm?->subjektif ?? $kunjungan->keluhan" />
                            <x-field name="objektif" label="O — Objektif (pemeriksaan fisik)" type="textarea" rows="4" :value="$pm?->objektif" />
                            <x-field name="asesmen" label="A — Asesmen" type="textarea" rows="4" :value="$pm?->asesmen" :disabled="$bukanDokter" />
                            <x-field name="plan" label="P — Rencana / edukasi" type="textarea" rows="4" :value="$pm?->plan" :disabled="$bukanDokter" />
                        </div>
                    </div>
                </div>
                </fieldset>

                {{-- Odontogram (poli gigi) --}}
                @if($pakaiOdonto)
                <fieldset class="contents" @disabled($bukanDokter)>
                <div x-show="tab==='odonto'" x-cloak class="card">
                    <div class="card-head">
                        <div class="card-title">Odontogram</div>
                        @if(! $kunjungan->odontogram && $odontoSebelumnya)
                            <span class="text-xs text-slate-500">Dilanjutkan dari kunjungan {{ $odontoSebelumnya->kunjungan->tanggal->translatedFormat('d M Y') }}</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <x-odontogram :data="$odontoData" editable />
                        <x-field name="catatan_odontogram" label="Catatan odontogram" type="textarea" rows="2" :value="$kunjungan->odontogram?->catatan" class="mt-4" placeholder="mis. Oklusi normal, kalkulus +, OH sedang" />
                        @php
                            $mulutAwal = old('mulut', $kunjungan->odontogram?->mulut ?? []);
                            $mulutOpsi = config('satusehat_odontogram.mulut');
                        @endphp
                        <div class="mt-5 border-t border-slate-100 pt-4"
                             x-data="{ oklusi: @js(array_values((array) ($mulutAwal['oklusi'] ?? []))), buka: false, nama: @js(array_map(fn ($o) => $o[0], $mulutOpsi['oklusi'][3])),
                                       diastema: @js($mulutAwal['diastema'] ?? ''), anomali: @js($mulutAwal['anomali'] ?? ''),
                                       toggle(o) { this.oklusi = this.oklusi.includes(o) ? this.oklusi.filter(x => x !== o) : [...this.oklusi, o]; } }">
                            <div class="mb-3 text-sm font-bold text-slate-800">Pemeriksaan mulut</div>
                            <div class="grid gap-3 sm:grid-cols-[minmax(0,12rem)_1fr] sm:items-center">
                                <div class="text-sm text-slate-600">Oklusi</div>
                                <div class="relative" @click.outside="buka = false" @keydown.escape="buka = false">
                                    <template x-for="o in oklusi"><input type="hidden" name="mulut[oklusi][]" :value="o"></template>
                                    <button type="button" @click="buka = !buka" class="input flex w-full items-center justify-between gap-2 py-1.5 text-left">
                                        <span class="truncate" :class="oklusi.length ? '' : 'text-slate-400'" x-text="oklusi.length ? oklusi.map(o => nama[o]).join(', ') : 'Pilih oklusi…'"></span>
                                        <span class="flex shrink-0 items-center gap-2">
                                            <span x-show="oklusi.length" x-cloak class="rounded-md bg-brand-50 px-1.5 text-xs font-bold text-brand-700" x-text="oklusi.length"></span>
                                            <x-icon name="chevron-down" class="size-4 text-slate-400" />
                                        </span>
                                    </button>
                                    <div x-show="buka" x-cloak class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
                                        @foreach($mulutOpsi['oklusi'][3] as $o => $info)
                                            <button type="button" @click="toggle(@js($o))" class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm hover:bg-slate-50">
                                                <span class="grid size-4 shrink-0 place-items-center rounded border" :class="oklusi.includes(@js($o)) ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-300 bg-white text-transparent'"><x-icon name="check" class="size-3" /></span>
                                                <span>{{ $info[0] }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                                @foreach(['torus_palatinus', 'torus_mandibularis', 'palatum'] as $m)
                                    <div class="text-sm text-slate-600">{{ $mulutOpsi[$m][0] }}</div>
                                    <select name="mulut[{{ $m }}]" class="input">
                                        <option value="">—</option>
                                        @foreach($mulutOpsi[$m][3] as $o => $info)<option value="{{ $o }}" @selected(($mulutAwal[$m] ?? null) === $o)>{{ $info[0] }}</option>@endforeach
                                    </select>
                                @endforeach
                                @foreach(['diastema', 'anomali'] as $m)
                                    <div class="text-sm text-slate-600">{{ $mulutOpsi[$m][0] }}</div>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <select name="mulut[{{ $m }}]" x-model="{{ $m }}" class="input">
                                            <option value="">—</option>
                                            @foreach($mulutOpsi[$m][3] as $o => $info)<option value="{{ $o }}">{{ $info[0] }}</option>@endforeach
                                        </select>
                                        <input type="text" x-show="{{ $m }} === 'ada'" x-cloak name="mulut[{{ $m }}_ket]" value="{{ $mulutAwal[$m.'_ket'] ?? '' }}" maxlength="100" class="input" placeholder="Keterangan (opsional)">
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @php
                            $klinisAwal = old('klinis', $kunjungan->odontogram?->klinis ?? []);
                            $cfgGigi = config('satusehat_gigi');
                        @endphp
                        <div class="mt-5 border-t border-slate-100 pt-4">
                            <div class="mb-3 text-sm font-bold text-slate-800">Kondisi klinis gigi</div>
                            <div class="grid gap-3 sm:grid-cols-[minmax(0,12rem)_1fr] sm:items-center">
                                @if($p->jenis_kelamin === 'P')
                                    <div class="text-sm text-slate-600">Status kehamilan</div>
                                    <select name="klinis[kehamilan]" class="input">
                                        <option value="">—</option>
                                        @foreach($cfgGigi['kehamilan']['nilai'] as $o => $info)<option value="{{ $o }}" @selected(($klinisAwal['kehamilan'] ?? null) === $o)>{{ $info[0] }}</option>@endforeach
                                    </select>
                                @endif
                                <div class="text-sm text-slate-600">Prognosis</div>
                                <select name="klinis[prognosis]" class="input">
                                    <option value="">—</option>
                                    @foreach($cfgGigi['prognosis']['nilai'] as $o => $info)<option value="{{ $o }}" @selected(($klinisAwal['prognosis'] ?? null) === $o)>{{ $info[0] }}</option>@endforeach
                                </select>
                            </div>
                            <div class="mt-4" x-data="{ ohis: false }">
                                <button type="button" @click="ohis = !ohis" class="flex w-full items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-left text-sm font-semibold text-slate-700 ring-1 ring-slate-200">
                                    <span>Indeks OHIS (6 gigi indeks)</span><span class="text-xs text-slate-400" x-text="ohis ? 'Tutup' : 'Buka'"></span>
                                </button>
                                <div x-show="ohis" x-cloak class="mt-3 overflow-x-auto">
                                    <table class="w-full text-sm">
                                        <thead><tr class="text-left text-xs text-slate-500"><th class="py-1 pr-3 font-medium">Gigi indeks</th><th class="py-1 pr-3 font-medium">Debris (0-3)</th><th class="py-1 font-medium">Kalkulus (0-3)</th></tr></thead>
                                        <tbody>
                                            @foreach($cfgGigi['ohis']['gigi'] as $fdi => $sisi)
                                                <tr class="border-t border-slate-100">
                                                    <td class="py-1.5 pr-3 text-slate-600">{{ $fdi }} <span class="text-xs text-slate-400">({{ $sisi }})</span></td>
                                                    @foreach(['debris', 'kalkulus'] as $jenis)
                                                        <td class="py-1.5 pr-3"><select name="klinis[ohis][{{ $jenis }}][{{ $fdi }}]" class="input">
                                                            <option value="">—</option>
                                                            @foreach([0, 1, 2, 3] as $n)<option value="{{ $n }}" @selected(isset($klinisAwal['ohis'][$jenis][$fdi]) && (string) $klinisAwal['ohis'][$jenis][$fdi] === (string) $n)>{{ $n }}</option>@endforeach
                                                        </select></td>
                                                    @endforeach
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                </fieldset>
                @endif

                @if($imunisasi)
                {{-- Imunisasi --}}
                <fieldset class="contents" @disabled($bukanDokter)>
                <div x-show="tab==='imun'" x-cloak class="space-y-6"
                     x-data="{ imun: @js($imunInit), vaksins: @js($imunisasi['vaksins']->keyBy('id')->map->only(['nama', 'antigen', 'rute'])),
                               tambah() { this.imun.push({ vaksin_id: '', dosis_ke: 1, program: 'rutin', no_batch: '', kedaluwarsa: '', rute: 'IM', lokasi: '', catatan: '' }) },
                               pilih(r) { const v = this.vaksins[r.vaksin_id]; if (v) { r.rute = v.rute; if (v.rute === 'PO') r.lokasi = 'MO' } } }">
                    <input type="hidden" name="imunisasi_form" value="1">
                    <div class="card">
                        <div class="card-head"><div class="card-title">Vaksin yang diberikan hari ini</div>
                            <button type="button" @click="tambah()" class="btn btn-secondary btn-sm"><x-icon name="plus" class="size-4" /> Tambah vaksin</button></div>
                        <div class="card-body space-y-3">
                            @foreach($errors->getMessages() as $k => $m)
                                @if(str_starts_with($k, 'imunisasi'))<p class="error">{{ $m[0] }}</p>@endif
                            @endforeach
                            <template x-for="(r, i) in imun" :key="i">
                                <div class="grid gap-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200 md:grid-cols-6">
                                    <div class="md:col-span-2"><label class="label">Vaksin</label>
                                        <select :name="`imunisasi[${i}][vaksin_id]`" x-model="r.vaksin_id" @change="pilih(r)" class="input" required>
                                            <option value="">— pilih —</option>
                                            @foreach($imunisasi['vaksins'] as $v)<option value="{{ $v->id }}">{{ $v->nama }}</option>@endforeach
                                        </select></div>
                                    <div><label class="label">Dosis ke</label><input type="number" min="1" max="10" :name="`imunisasi[${i}][dosis_ke]`" x-model="r.dosis_ke" class="input" required></div>
                                    <div><label class="label">Program</label>
                                        <select :name="`imunisasi[${i}][program]`" x-model="r.program" class="input">@foreach(\App\Models\Imunisasi::PROGRAM as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                                    <div><label class="label">No. batch</label><input :name="`imunisasi[${i}][no_batch]`" x-model="r.no_batch" class="input font-mono" required></div>
                                    <div><label class="label">Kedaluwarsa</label><input type="date" :name="`imunisasi[${i}][kedaluwarsa]`" x-model="r.kedaluwarsa" class="input" required></div>
                                    <div><label class="label">Rute</label>
                                        <select :name="`imunisasi[${i}][rute]`" x-model="r.rute" class="input">@foreach(\App\Models\Imunisasi::RUTE as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                                    <div><label class="label">Lokasi</label>
                                        <select :name="`imunisasi[${i}][lokasi]`" x-model="r.lokasi" class="input"><option value="">—</option>@foreach(\App\Models\Imunisasi::LOKASI as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                                    <div class="md:col-span-3"><label class="label">Catatan / KIPI</label><input :name="`imunisasi[${i}][catatan]`" x-model="r.catatan" class="input" placeholder="mis. demam ringan pasca imunisasi"></div>
                                    <div class="flex items-end justify-end"><button type="button" @click="imun.splice(i,1)" class="btn btn-ghost btn-sm text-rose-600"><x-icon name="trash" class="size-4" /> Hapus</button></div>
                                </div>
                            </template>
                            <p x-show="!imun.length" class="text-sm text-slate-400">Belum ada vaksin dicatat untuk kunjungan ini.</p>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-head"><div class="card-title">Jadwal imunisasi rutin</div><span class="text-xs text-slate-400">usia {{ $p->umur }}</span></div>
                        <div class="card-body grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                            @foreach($imunisasi['jadwal'] as $j)
                                <div @class(['rounded-xl px-3 py-2 text-sm ring-1',
                                    'bg-emerald-50 text-emerald-800 ring-emerald-200' => $j['status'] === 'sudah',
                                    'bg-amber-50 text-amber-900 ring-amber-200' => $j['status'] === 'jatuh_tempo',
                                    'bg-white text-slate-400 ring-slate-200' => $j['status'] === 'belum'])>
                                    <div class="font-semibold">{{ $j['label'] }}</div>
                                    <div class="text-xs">{{ $j['usia'] }} bln · @if($j['status'] === 'sudah'){{ $j['tanggal']->format('d/m/Y') }}@elseif($j['status'] === 'jatuh_tempo')jatuh tempo @else belum waktunya @endif</div>
                                </div>
                            @endforeach
                        </div>
                        <p class="px-5 pb-4 text-xs text-slate-400">Ringkasan jadwal program imunisasi rutin; ikuti kebijakan program imunisasi yang berlaku.</p>
                    </div>
                </div>
                </fieldset>
                @endif

                {{-- Rujukan lanjut (tampil bila tindak lanjut = rujuk) --}}
                <fieldset class="contents" @disabled($bukanDokter)>
                <div x-show="tl==='rujuk'" x-cloak>
                    <x-rujukan-form :kunjungan="$kunjungan" />
                </div>
                </fieldset>

                {{-- Diagnosa & tindakan --}}
                <fieldset class="contents" @disabled($bukanDokter)>
                <div x-show="tab==='dx'" x-cloak class="space-y-6">
                    <div class="card">
                        <div class="card-head"><div class="card-title">Diagnosa (ICD-10)</div></div>
                        <div class="card-body">
                            <div x-data="lookup('{{ route('lookup.icd10') }}')" class="relative">
                                <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" @keydown.enter.prevent="items[0] && (addDx(items[0]), q='', open=false)" class="input" placeholder="Cari kode / nama penyakit, mis. J06 atau demam…">
                                <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                    <template x-for="d in items" :key="d.id"><button type="button" @click="addDx(d); q=''; open=false" class="flex w-full gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50"><b class="w-14 font-mono text-brand-700" x-text="d.kode"></b><span x-text="d.nama"></span></button></template>
                                    <div x-show="!items.length" class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan.</div>
                                </div>
                            </div>
                            @error('diagnosa')<p class="error">{{ $message }}</p>@enderror
                            <div class="mt-4 space-y-2">
                                <template x-for="(d, i) in diagnosa" :key="d.icd10_id">
                                    <div class="flex items-center gap-3 rounded-xl bg-slate-50 px-3 py-2">
                                        <input type="hidden" :name="`diagnosa[${i}][icd10_id]`" :value="d.icd10_id">
                                        <b class="w-14 font-mono text-sm text-brand-700" x-text="d.kode"></b>
                                        <span class="flex-1 text-sm" x-text="d.nama"></span>
                                        <select :name="`diagnosa[${i}][jenis]`" x-model="d.jenis" class="input w-32 py-1.5 text-xs"><option value="primer">Primer</option><option value="sekunder">Sekunder</option></select>
                                        <button type="button" @click="diagnosa.splice(i,1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button>
                                    </div>
                                </template>
                                <p x-show="!diagnosa.length" class="text-sm text-slate-400">Belum ada diagnosa.</p>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-head"><div class="card-title">Tindakan</div><span class="text-sm font-bold text-slate-700" x-text="rupiah(totalTx)"></span></div>
                        <div class="card-body">
                            <div x-data="lookup('{{ route('lookup.tindakan') }}')" class="relative">
                                <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" class="input" placeholder="Cari tindakan, mis. nebulizer, jahit…">
                                <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                    <template x-for="t in items" :key="t.id"><button type="button" @click="addTx(t); q=''; open=false" class="flex w-full justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50"><span x-text="t.nama"></span><span class="text-slate-500" x-text="rupiah(t.tarif)"></span></button></template>
                                    <div x-show="!items.length" class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan.</div>
                                </div>
                            </div>
                            <div class="mt-4 space-y-2">
                                <template x-for="(t, i) in tindakan" :key="t.tindakan_id">
                                    <div class="flex items-center gap-3 rounded-xl bg-slate-50 px-3 py-2">
                                        <input type="hidden" :name="`tindakan[${i}][tindakan_id]`" :value="t.tindakan_id">
                                        <span class="flex-1 text-sm" x-text="t.nama"></span>
                                        <input type="number" min="1" :name="`tindakan[${i}][qty]`" x-model.number="t.qty" class="input w-20 py-1.5 text-center">
                                        <span class="w-28 text-right text-sm font-semibold" x-text="rupiah(t.tarif * t.qty)"></span>
                                        <button type="button" @click="tindakan.splice(i,1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button>
                                    </div>
                                </template>
                                <p x-show="!tindakan.length" class="text-sm text-slate-400">Tidak ada tindakan.</p>
                            </div>
                        </div>
                    </div>
                </div>
                </fieldset>

                @if($penunjang->isNotEmpty())
                <fieldset class="contents" @disabled($bukanDokter)>
                <div x-show="tab==='pj'" x-cloak class="space-y-6">
                    @error('penunjang')<div class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">{{ $message }}</div>@enderror
                    @include('pemeriksaan.penunjang')
                </div>
                </fieldset>
                @endif

                {{-- Resep --}}
                @if($pakaiFarmasi)
                <fieldset class="contents" @disabled($bukanDokter)>
                <div x-show="tab==='rx'" x-cloak class="card">
                    <div class="card-head"><div class="card-title">Resep obat</div><span class="text-sm font-bold text-slate-700" x-text="rupiah(totalRx)"></span></div>
                    <div class="card-body">
                        @if($p->alergi_lengkap)<div class="mb-3 rounded-xl bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">⚠ Perhatikan alergi pasien: {{ $p->alergi_lengkap }}</div>@endif
                        <div x-data="lookup('{{ route('lookup.obat') }}')" class="relative">
                            <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" class="input" placeholder="Cari nama obat…">
                            <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                <template x-for="o in items" :key="o.id">
                                    <button type="button" @click="if (o.stok > 0) { addRx(o); q=''; open=false }" :class="o.stok <= 0 && 'opacity-50 cursor-not-allowed'" class="flex w-full justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50">
                                        <span x-text="o.nama"></span><span class="text-xs text-slate-500" x-text="'stok ' + o.stok + ' ' + o.satuan + ' · ' + rupiah(o.harga_jual)"></span>
                                    </button>
                                </template>
                                <div x-show="!items.length" class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan.</div>
                            </div>
                        </div>
                        @error('resep')<p class="error">{{ $message }}</p>@enderror
                        <div class="mt-4 space-y-2">
                            <template x-for="(r, i) in resep" :key="r.obat_id">
                                <div class="grid grid-cols-12 items-center gap-2 rounded-xl bg-slate-50 px-3 py-2">
                                    <input type="hidden" :name="`resep[${i}][obat_id]`" :value="r.obat_id">
                                    <div class="col-span-12 md:col-span-4"><div class="text-sm font-semibold" x-text="r.nama"></div><div class="text-xs" :class="r.qty > r.stok ? 'text-rose-600 font-semibold' : 'text-slate-400'" x-text="'stok ' + r.stok + ' ' + r.satuan"></div></div>
                                    <input type="number" min="1" :name="`resep[${i}][qty]`" x-model.number="r.qty" class="input col-span-3 py-1.5 text-center md:col-span-2">
                                    <input :name="`resep[${i}][aturan_pakai]`" x-model="r.aturan_pakai" list="aturan" class="input col-span-6 py-1.5 text-sm md:col-span-4" placeholder="Aturan pakai">
                                    <div class="col-span-3 flex items-center justify-end gap-2 md:col-span-2"><span class="text-sm font-semibold" x-text="rupiah(r.harga * r.qty)"></span><button type="button" @click="resep.splice(i,1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button></div>
                                </div>
                            </template>
                            <p x-show="!resep.length" class="text-sm text-slate-400">Belum ada obat diresepkan.</p>
                        </div>
                        <datalist id="aturan">@foreach(['3 x 1 sesudah makan', '2 x 1 sesudah makan', '1 x 1 sesudah makan', '3 x 1 sebelum makan', '3 x 1 bila demam', '1 x 1 malam hari', 'Oleskan 2 x sehari', '3 x 1 sendok takar'] as $a)<option value="{{ $a }}">@endforeach</datalist>
                        <x-field name="catatan_resep" label="Catatan untuk apoteker" :value="$kunjungan->resep?->catatan" class="mt-4" />
                    </div>
                </div>
                </fieldset>
                @endif
            </div>

            {{-- Sidebar --}}
            <div class="space-y-6">
                <fieldset class="contents" @disabled($bukanDokter)>
                <div class="card">
                    <div class="card-head"><div class="card-title">Tindak lanjut</div></div>
                    <div class="card-body space-y-3">
                        <div class="grid grid-cols-3 gap-2">
                            @foreach(['pulang' => 'Pulang', 'kontrol' => 'Kontrol', 'rujuk' => 'Rujuk'] as $v => $l)
                                <label class="cursor-pointer rounded-xl py-2 text-center text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400">
                                    <input type="radio" name="tindak_lanjut" value="{{ $v }}" x-model="tl" class="sr-only">{{ $l }}
                                </label>
                            @endforeach
                        </div>
                        <p x-show="tl==='rujuk'" x-cloak class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Lengkapi data rujukan pada panel <b>Rujukan lanjut</b> di sebelah kiri.</p>
                        @if(\App\Models\Outlet::aktif()->rawat_inap)
                            <a href="{{ route('rawat-inap.create', ['kunjungan_id' => $kunjungan->id]) }}" class="flex items-center justify-center gap-2 rounded-xl py-2 text-sm font-semibold text-violet-700 ring-1 ring-violet-200 hover:bg-violet-50">
                                <x-icon name="layers" class="size-4" /> Rawat inapkan pasien</a>
                        @endif
                        <div x-show="tl==='kontrol'" x-cloak><x-field name="tanggal_kontrol" label="Tanggal kontrol" type="date" :value="$pm?->tanggal_kontrol?->format('Y-m-d')" :min="now()->addDay()->format('Y-m-d')" /></div>
                        <x-field name="kondisi_pulang" label="Kondisi saat meninggalkan RS" type="select" :value="$pm?->kondisi_pulang"
                                 :options="['' => '—'] + collect(config('satusehat_kondisi_pulang'))->map(fn ($k) => $k[0])->all()" hint="Opsional. Dikirim ke SATUSEHAT sebagai kondisi pasien saat pulang." />
                    </div>
                </div>
                </fieldset>
                <div class="card">
                    <div class="card-head"><div class="card-title">Estimasi biaya</div></div>
                    <div class="card-body space-y-2 text-sm">
                        <div class="flex justify-between"><span class="text-slate-500">Konsultasi</span><span>Rp {{ number_format($konsul, 0, ',', '.') }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Tindakan</span><span x-text="rupiah(totalTx)"></span></div>
                        @php $biayaPenunjang = \App\Services\Penunjang::totalKunjungan($kunjungan); @endphp
                        @if($biayaPenunjang > 0)<div class="flex justify-between"><span class="text-slate-500">Lab & radiologi <span class="text-[11px]">(tersimpan)</span></span><span>Rp {{ number_format($biayaPenunjang, 0, ',', '.') }}</span></div>@endif
                        @if($pakaiFarmasi)<div class="flex justify-between"><span class="text-slate-500">Obat</span><span x-text="rupiah(totalRx)"></span></div>@endif
                        <div class="flex justify-between border-t border-slate-100 pt-2 font-bold text-slate-800"><span>Total</span><span x-text="rupiah({{ $konsul + $biayaPenunjang }} + totalTx + totalRx)"></span></div>
                    </div>
                </div>
                <fieldset class="contents" @disabled($lihatSaja)>
                <div class="card">
                    <div class="card-head"><div class="card-title">Info medis pasien</div><span class="text-[11px] text-slate-400">tersimpan di data pasien</span></div>
                    <div class="card-body space-y-3">
                        <input type="hidden" name="info_medis_form" value="1">
                        <x-field name="golongan_darah" label="Golongan darah" type="select" :value="$p->golongan_darah" :options="['' => 'Tidak diketahui', 'A' => 'A', 'B' => 'B', 'AB' => 'AB', 'O' => 'O']" />
                        <x-field name="rhesus" label="Rhesus" type="select" :value="$p->rhesus" :options="['' => 'Tidak diketahui', '+' => 'Positif (+)', '-' => 'Negatif (-)']" />
                        <x-field name="alergi" label="Riwayat alergi" :value="$p->alergi" placeholder="mis. Amoxicillin, seafood — kosongkan bila tidak ada" />
                        <x-field name="riwayat_penyakit" label="Riwayat penyakit dahulu" type="textarea" rows="2" :value="$p->riwayat_penyakit" placeholder="mis. DM tipe 2 sejak 2019" />
                        <x-field name="riwayat_keluarga" label="Riwayat penyakit keluarga" type="textarea" rows="2" :value="$p->riwayat_keluarga" placeholder="mis. Ayah hipertensi" />
                    </div>
                </div>
                </fieldset>

                @unless($terkunci || $lihatSaja)
                <div class="card space-y-2 p-4">
                    @unless($bukanDokter)
                    <button name="aksi" value="selesai" class="btn btn-primary w-full py-3" onclick="return confirm('Selesaikan pemeriksaan? Rekam medis akan difinalisasi atas nama Anda dan tidak dapat diubah lagi (koreksi via addendum).')"><x-icon name="check" class="size-4" /> Selesai &amp; Kirim ke Kasir</button>
                    @endunless
                    <button name="aksi" value="simpan" class="btn btn-secondary w-full">Simpan Draf</button>
                </div>
                @endunless

                <div class="card">
                    <div class="card-head"><div class="card-title">Riwayat kunjungan</div><a href="{{ route('rekam-medis.pasien', $p) }}" target="_blank" class="text-xs font-semibold text-brand-600 hover:underline">Buka RME</a></div>
                    <div class="divide-y divide-slate-100">
                        @forelse($riwayat as $r)
                            <a href="{{ route('rekam-medis.show', $r) }}" target="_blank" class="block px-5 py-3 hover:bg-slate-50">
                                <div class="flex justify-between text-xs"><b class="text-slate-700">{{ $r->tanggal->translatedFormat('d M Y') }}</b><span class="text-slate-400">{{ $r->poli->nama }}</span></div>
                                <div class="mt-1 text-sm">@foreach($r->diagnosas as $d)<span class="font-mono text-brand-700">{{ $d->icd10->kode }}</span> {{ $d->icd10->nama }}@if(!$loop->last), @endif @endforeach</div>
                                @if($r->resep)<div class="mt-1 truncate text-xs text-slate-400">Rx: {{ $r->resep->items->map(fn ($i) => $i->obat->nama)->join(', ') }}</div>@endif
                            </a>
                        @empty
                            <p class="px-5 py-4 text-sm text-slate-400">Kunjungan pertama.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </fieldset>
    </form>
</x-layouts.app>
