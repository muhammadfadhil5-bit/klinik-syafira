@php
    $p = $kunjungan->pasien;
    $nilai = fn (string $k) => old($k, $t?->{$k});
    $init = collect(['jenis_kasus', 'airway', 'breathing', 'circulation', 'gcs_e', 'gcs_v', 'gcs_m', 'td_sistolik', 'td_diastolik', 'nadi', 'respirasi', 'suhu', 'spo2', 'nyeri', 'level'])
        ->mapWithKeys(fn ($k) => [$k => $nilai($k)])->all();
    $init['airway'] ??= 'bebas'; $init['breathing'] ??= 'normal'; $init['circulation'] ??= 'normal'; $init['jenis_kasus'] ??= 'non_trauma';
    $skalaJatuh = \App\Models\Skrining::skalaJatuhUntuk($p);
    $tabelJatuh = $skalaJatuh === 'morse' ? \App\Models\Skrining::MORSE : \App\Models\Skrining::HUMPTY_DUMPTY;
    $jatuhAuto = $skalaJatuh === 'humpty_dumpty' ? \App\Models\Skrining::hitungJatuh($p, [])['item']['umur'] + \App\Models\Skrining::hitungJatuh($p, [])['item']['jenis_kelamin'] : 0;
    $init['kajian_jatuh'] = old('kajian_jatuh', $t?->skala_jatuh === null ? '' : ($t->skala_jatuh === 'edmonson' ? 'edmonson' : 'umur'));
    $init['skor_edmonson'] = old('skor_edmonson', $t?->skala_jatuh === 'edmonson' ? $t->skor_jatuh : null);
    $init['jatuh'] = collect($tabelJatuh)->mapWithKeys(fn ($v, $kode) => [$kode => (int) old("jatuh.$kode", $t?->item_jatuh[$kode] ?? min(array_keys($v[1])))])->all();
    $level = collect(\App\Models\IgdTriase::LEVEL)->map(fn ($v) => ['label' => $v[0], 'warna' => $v[1], 'target' => $v[2]]);
@endphp
<x-layouts.app :title="'Triase — '.$p->nama">
    <a href="{{ route('igd.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> IGD</a>

    <div class="card mb-6 flex flex-wrap items-center gap-4 p-5">
        <div class="min-w-48 flex-1">
            <h1 class="text-xl font-extrabold text-slate-800">{{ $p->nama }}</h1>
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                <span>RM <b class="font-mono text-slate-700">{{ $p->no_rm }}</b></span><span>{{ $p->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ $p->umur }}</span>
                <span>Tiba {{ $t->tiba_at->format('H:i') }} ({{ $t->tiba_at->diffForHumans() }})</span><span>{{ \App\Models\IgdTriase::CARA_DATANG[$t->cara_datang] ?? '' }}</span>
            </div>
            <div class="mt-1 text-sm"><b>Keluhan:</b> {{ $kunjungan->keluhan }}</div>
            @if($p->alergi_lengkap)<div class="mt-1 text-xs font-semibold text-rose-700">⚠ Alergi: {{ $p->alergi_lengkap }}</div>@endif
        </div>
        @if(\App\Models\Outlet::aktif()->modul('satusehat') && auth()->user()->hasRole('perawat', 'bidan', 'dokter'))
            <a href="{{ route('ssrme.index', [$p, 'kunjungan' => $kunjungan->id]) }}" class="btn btn-secondary" title="SATUSEHAT Rekam Medis: riwayat pasien dari seluruh fasyankes (perlu persetujuan pasien)"><x-icon name="shield" class="size-4" /> RME Nasional</a>
        @endif
    </div>

    <form method="POST" action="{{ route('igd.triase.simpan', $kunjungan) }}" class="grid gap-6 xl:grid-cols-3"
          x-data="{ ...@js($init), lv: @js($level), jatuhAuto: @js($jatuhAuto), skalaJatuh: @js($skalaJatuh), pilihManual: @js(old('level', $t?->level) !== null),
                n(v) { return v === '' || v === null || v === undefined ? null : Number(v) },
                get gcs() { return this.n(this.gcs_e) && this.n(this.gcs_v) && this.n(this.gcs_m) ? this.n(this.gcs_e) + this.n(this.gcs_v) + this.n(this.gcs_m) : null },
                get saran() {
                    const s = this.n(this.td_sistolik), hr = this.n(this.nadi), rr = this.n(this.respirasi), o2 = this.n(this.spo2), t = this.n(this.suhu), ny = this.n(this.nyeri), g = this.gcs;
                    if (this.airway === 'total' || ['henti', 'distres_berat'].includes(this.breathing) || ['henti', 'syok'].includes(this.circulation)
                        || (g !== null && g <= 8) || (s !== null && s < 80) || (o2 !== null && o2 < 85) || (rr !== null && (rr < 8 || rr > 35)) || (hr !== null && (hr < 40 || hr > 150))) return 1;
                    if (this.airway === 'parsial' || this.breathing === 'distres_ringan' || this.circulation === 'pucat' || (g !== null && g <= 12)
                        || (s !== null && (s < 90 || s >= 200)) || (o2 !== null && o2 < 90) || (rr !== null && (rr < 10 || rr > 30)) || (hr !== null && (hr < 50 || hr > 130)) || (ny !== null && ny >= 8)) return 2;
                    if ((g !== null && g < 15) || (s !== null && (s < 100 || s >= 180)) || (o2 !== null && o2 < 94) || (rr !== null && rr > 24) || (hr !== null && hr > 110)
                        || (t !== null && (t >= 39 || t < 35)) || (ny !== null && ny >= 5) || this.jenis_kasus === 'trauma') return 3;
                    if ((ny !== null && ny >= 1) || (t !== null && t >= 37.5)) return 4;
                    return 5;
                },
                get skorJatuh() {
                    if (this.kajian_jatuh === 'edmonson') return this.n(this.skor_edmonson);
                    return Object.values(this.jatuh).reduce((a, b) => a + Number(b), 0) + this.jatuhAuto;
                },
                get risikoJatuh() {
                    const s = this.skorJatuh, a = this.kajian_jatuh === 'edmonson' ? 'edmonson' : this.skalaJatuh;
                    if (s === null || this.kajian_jatuh === '') return null;
                    const batas = { morse: [45, 25], humpty_dumpty: [12, null], edmonson: [90, null] }[a];
                    return s >= batas[0] ? 'Tinggi' : (batas[1] !== null && s >= batas[1] ? 'Sedang' : 'Rendah');
                },
                get levelAkhir() { return this.pilihManual && this.level !== null && this.level !== '' ? Number(this.level) : this.saran },
                get lebihRingan() { return this.levelAkhir !== 0 && this.levelAkhir > this.saran } }"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
        @csrf @method('PUT')
        <input type="hidden" name="level" :value="levelAkhir">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Survei primer (ABC)</div>
                    <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-xs font-semibold">
                        @foreach(['non_trauma' => 'Non-trauma', 'trauma' => 'Trauma'] as $v => $l)
                            <label class="cursor-pointer rounded-lg px-3 py-1 has-checked:bg-white has-checked:text-brand-700 has-checked:shadow-sm"><input type="radio" name="jenis_kasus" value="{{ $v }}" x-model="jenis_kasus" class="sr-only">{{ $l }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="card-body space-y-4">
                    @foreach(['airway' => ['A — Airway', \App\Models\IgdTriase::AIRWAY], 'breathing' => ['B — Breathing', \App\Models\IgdTriase::BREATHING], 'circulation' => ['C — Circulation', \App\Models\IgdTriase::CIRCULATION]] as $f => [$label, $opsi])
                        <div>
                            <span class="label">{{ $label }}</span>
                            <div class="flex flex-wrap gap-2">
                                @foreach($opsi as $v => $l)
                                    <label @class(['cursor-pointer rounded-xl px-3 py-1.5 text-sm font-semibold ring-1 ring-slate-200',
                                        'has-checked:bg-emerald-50 has-checked:text-emerald-700 has-checked:ring-emerald-400' => $loop->first,
                                        'has-checked:bg-rose-50 has-checked:text-rose-700 has-checked:ring-rose-400' => ! $loop->first])>
                                        <input type="radio" name="{{ $f }}" value="{{ $v }}" x-model="{{ $f }}" class="sr-only">{{ $l }}</label>
                                @endforeach
                            </div>
                            @error($f)<p class="error">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <div x-show="jenis_kasus==='trauma'" x-cloak><x-field name="mekanisme" label="Mekanisme cedera" :value="$t->mekanisme" /></div>
                    <x-field name="exposure" label="E — Exposure (hasil pemeriksaan tubuh terbuka: luka, memar, suhu tubuh, dan sebagainya)" :value="$t->exposure" />
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">D — Disability (GCS) & tanda vital</div><span class="text-sm">GCS <b x-text="gcs ?? '—'"></b></span></div>
                <div class="card-body grid grid-cols-2 gap-4 md:grid-cols-4">
                    <div><label class="label">Mata (E)</label><select name="gcs_e" x-model="gcs_e" class="input"><option value="">—</option>@foreach([4 => 'Spontan', 3 => 'Perintah', 2 => 'Nyeri', 1 => 'Tidak ada'] as $v => $l)<option value="{{ $v }}">{{ $v }} · {{ $l }}</option>@endforeach</select></div>
                    <div><label class="label">Verbal (V)</label><select name="gcs_v" x-model="gcs_v" class="input"><option value="">—</option>@foreach([5 => 'Orientasi baik', 4 => 'Bingung', 3 => 'Kata tak tepat', 2 => 'Suara', 1 => 'Tidak ada'] as $v => $l)<option value="{{ $v }}">{{ $v }} · {{ $l }}</option>@endforeach</select></div>
                    <div><label class="label">Motorik (M)</label><select name="gcs_m" x-model="gcs_m" class="input"><option value="">—</option>@foreach([6 => 'Ikut perintah', 5 => 'Lokalisasi nyeri', 4 => 'Menghindar', 3 => 'Fleksi abnormal', 2 => 'Ekstensi', 1 => 'Tidak ada'] as $v => $l)<option value="{{ $v }}">{{ $v }} · {{ $l }}</option>@endforeach</select></div>
                    <div><label class="label">Nyeri (0–10)</label><input type="number" min="0" max="10" name="nyeri" x-model="nyeri" class="input"></div>
                    <div><label class="label">TD sistolik</label><input type="number" name="td_sistolik" x-model="td_sistolik" class="input" placeholder="mmHg"></div>
                    <div><label class="label">TD diastolik</label><input type="number" name="td_diastolik" x-model="td_diastolik" class="input" placeholder="mmHg"></div>
                    <div><label class="label">Nadi</label><input type="number" name="nadi" x-model="nadi" class="input" placeholder="x/menit"></div>
                    <div><label class="label">Respirasi</label><input type="number" name="respirasi" x-model="respirasi" class="input" placeholder="x/menit"></div>
                    <div><label class="label">Suhu</label><input type="number" step="0.1" name="suhu" x-model="suhu" class="input" placeholder="°C"></div>
                    <div><label class="label">SpO₂</label><input type="number" name="spo2" x-model="spo2" class="input" placeholder="%"></div>
                </div>
                @if($errors->hasAny(['gcs_e', 'gcs_v', 'gcs_m', 'td_sistolik', 'td_diastolik', 'nadi', 'respirasi', 'suhu', 'spo2', 'nyeri']))
                    <div class="px-5 pb-4 text-sm text-rose-600">@foreach(['gcs_e', 'gcs_v', 'gcs_m', 'td_sistolik', 'td_diastolik', 'nadi', 'respirasi', 'suhu', 'spo2', 'nyeri'] as $f)@error($f)<div>{{ $message }}</div>@enderror @endforeach</div>
                @endif
            </div>
            <div class="card">
                <div class="card-head"><div class="card-title">Kajian risiko jatuh</div>
                    <span x-show="risikoJatuh" x-cloak class="text-sm">Skor <b x-text="skorJatuh"></b> · <b x-text="risikoJatuh"></b></span>
                </div>
                <div class="grid gap-3 p-5">
                    <div>
                        <label class="label">Skala</label>
                        <select name="kajian_jatuh" x-model="kajian_jatuh" class="input">
                            <option value="">Tidak dikaji</option>
                            <option value="umur">{{ $skalaJatuh === 'morse' ? 'Morse Fall Scale (dewasa)' : 'Humpty Dumpty Scale (anak)' }}</option>
                            <option value="edmonson">Edmonson Psychiatric Fall Risk Assessment (pasien psikiatri)</option>
                        </select>
                    </div>
                    <div x-show="kajian_jatuh === 'umur'" x-cloak class="grid gap-3 sm:grid-cols-2">
                        @foreach($tabelJatuh as $kode => [$labelJatuh, $pilihanJatuh])
                            <div>
                                <label class="label">{{ $labelJatuh }}</label>
                                <select name="jatuh[{{ $kode }}]" x-model="jatuh.{{ $kode }}" class="input">
                                    @foreach($pilihanJatuh as $nilaiJatuh => $ketJatuh)<option value="{{ $nilaiJatuh }}">{{ $ketJatuh }} ({{ $nilaiJatuh }})</option>@endforeach
                                </select>
                            </div>
                        @endforeach
                        @if($skalaJatuh === 'humpty_dumpty')
                            <p class="hint sm:col-span-2">Umur dan jenis kelamin dihitung otomatis dari data pasien (+<span x-text="jatuhAuto"></span>).</p>
                        @endif
                    </div>
                    <div x-show="kajian_jatuh === 'edmonson'" x-cloak>
                        <label class="label">Skor Edmonson</label>
                        <input type="number" min="0" name="skor_edmonson" x-model="skor_edmonson" class="input" placeholder="Total skor">
                        @error('skor_edmonson')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Level triase</div></div>
                <div class="card-body space-y-3">
                    <div class="rounded-xl p-3 text-sm ring-1 ring-slate-200">Saran sistem: <b x-text="saran + ' — ' + lv[saran].label"></b> <span class="text-xs text-slate-500" x-text="'(tanggap ≤ ' + lv[saran].target + ' menit)'"></span></div>
                    <div class="space-y-1.5">
                        @foreach([1, 2, 3, 4, 5, 0] as $lv)
                            @php [$l, $w, $target] = \App\Models\IgdTriase::LEVEL[$lv]; @endphp
                            <button type="button" @click="level = {{ $lv }}; pilihManual = true"
                                    :class="levelAkhir === {{ $lv }} ? 'ring-2 ring-{{ $w }}-500 bg-{{ $w }}-50' : 'ring-1 ring-slate-200'"
                                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm">
                                <span class="grid size-8 place-items-center rounded-lg bg-{{ $w }}-500 font-black text-white">{{ $lv ?: '✝' }}</span>
                                <span class="flex-1 font-semibold">{{ $l }}</span>
                                @if($lv > 0)<span class="text-xs text-slate-500">≤ {{ $target }}′</span>@endif
                            </button>
                        @endforeach
                    </div>
                    <button type="button" x-show="pilihManual" @click="pilihManual = false" class="text-xs font-semibold text-brand-600">Ikuti saran sistem</button>
                    <div x-show="lebihRingan" x-cloak>
                        <x-field name="alasan_level" label="Alasan memilih level lebih ringan" :value="$t->alasan_level" required />
                    </div>
                    <div>
                        <span class="label">Kategori triase (warna)</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach(\App\Models\IgdTriase::WARNA as $v => [$l])
                                <label class="cursor-pointer rounded-xl px-3 py-1.5 text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400">
                                    <input type="radio" name="warna_triase" value="{{ $v }}" @checked(old('warna_triase', $t->warna_triase) === $v) class="sr-only">{{ $l }}</label>
                            @endforeach
                        </div>
                        @error('warna_triase')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    @error('alasan_level')<p class="error">{{ $message }}</p>@enderror
                    @error('level')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <button class="btn btn-primary w-full py-3"><x-icon name="check" class="size-4" /> Simpan triase</button>
            @if($t->triase_at)<p class="text-center text-xs text-slate-500">Triase pertama {{ $t->triase_at->format('H:i') }} oleh {{ $t->petugas?->name }}</p>@endif
        </div>
    </fieldset></form>
</x-layouts.app>
