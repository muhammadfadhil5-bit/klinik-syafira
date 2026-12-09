<x-layouts.app title="SATUSEHAT">
    @php $mode = $client->mode(); @endphp
    <x-page-header title="Bridging SATUSEHAT" subtitle="Pengiriman data rawat jalan & rawat inap (kunjungan, diagnosa, tanda vital, tindakan, resep & pemberian obat, resume pulang) ke platform SATUSEHAT Kemenkes.">
        <x-slot:actions>
            @if(auth()->user()->hasRole('admin'))
                <a href="{{ route('satusehat.referensi') }}" class="btn btn-secondary"><x-icon name="database" class="size-4" /> Pemetaan</a>
            @endif
            <form method="POST" action="{{ route('satusehat.kirim-semua', ['tanggal' => $tanggal->format('Y-m-d')]) }}">@csrf
                <button class="btn btn-primary"><x-icon name="refresh" class="size-4" /> Kirim yang belum / gagal</button>
            </form>
        </x-slot:actions>
    </x-page-header>

    <div @class(['mb-6 flex flex-wrap items-center gap-3 rounded-xl px-4 py-3 text-sm ring-1',
        'bg-amber-50 text-amber-900 ring-amber-200' => $mode === 'simulasi',
        'bg-sky-50 text-sky-900 ring-sky-200' => $mode === 'staging',
        'bg-emerald-50 text-emerald-900 ring-emerald-200' => $mode === 'prod'])>
        <x-icon name="info" class="size-4 shrink-0" />
        @if($mode === 'simulasi')
            <span><b>Mode SIMULASI</b> — tidak ada data yang dikirim ke Kemenkes. Ubah <code class="rounded bg-white/70 px-1">SATUSEHAT_MODE</code> di <code class="rounded bg-white/70 px-1">.env</code> ke <b>staging</b> untuk uji sandbox, lalu <b>prod</b>.</span>
        @else
            <span><b>Mode {{ strtoupper($mode) }}</b> — {{ $client->baseUrl() }} · Org <span class="font-mono">{{ $client->orgId() }}</span>
                @unless($client->configured())<b class="text-rose-700">· Kredensial belum lengkap di .env</b>@endunless</span>
        @endif
    </div>

    @if(array_sum($kesiapan) > 0)
        <div class="mb-6 rounded-xl bg-white px-4 py-3 text-sm ring-1 ring-slate-200">
            <b class="text-slate-800">Kesiapan data:</b>
            @if($kesiapan['pasien_tanpa_nik'])<span class="ml-2 text-amber-700">{{ $kesiapan['pasien_tanpa_nik'] }} pasien tanpa NIK</span>@endif
            @if($kesiapan['dokter_tanpa_nik'])<span class="ml-2 text-rose-700">{{ $kesiapan['dokter_tanpa_nik'] }} dokter tanpa NIK</span>@endif
            @if($kesiapan['vaksin_tanpa_kfa'])<a href="{{ route('master.index', 'vaksin') }}" class="ml-2 text-amber-700 underline">{{ $kesiapan['vaksin_tanpa_kfa'] }} vaksin tanpa kode KFA</a>@endif
            @if($kesiapan['tindakan_tanpa_icd9'])<a href="{{ route('master.index', 'tindakan') }}" class="ml-2 text-amber-700 underline">{{ $kesiapan['tindakan_tanpa_icd9'] }} tindakan tanpa kode ICD-9-CM</a>@endif
            @if($kesiapan['obat_tanpa_kfa'])<span class="ml-2 text-amber-700">{{ $kesiapan['obat_tanpa_kfa'] }} obat tanpa kode KFA</span>@endif
            @if($kesiapan['ruang_tanpa_lokasi'])
                @if(auth()->user()->hasRole('admin'))<a href="{{ route('satusehat.referensi') }}" class="ml-2 text-slate-600 underline">{{ $kesiapan['ruang_tanpa_lokasi'] }} ruang rawat inap belum punya Location</a>
                @else<span class="ml-2 text-slate-600">{{ $kesiapan['ruang_tanpa_lokasi'] }} ruang rawat inap belum punya Location (dibuat otomatis)</span>@endif
            @endif
            @if($kesiapan['bed_tanpa_lokasi'] ?? 0)
                @if(auth()->user()->hasRole('admin'))<a href="{{ route('satusehat.referensi') }}" class="ml-2 text-slate-600 underline">{{ $kesiapan['bed_tanpa_lokasi'] }} bed belum punya Location</a>
                @else<span class="ml-2 text-slate-600">{{ $kesiapan['bed_tanpa_lokasi'] }} bed belum punya Location (dibuat otomatis)</span>@endif
            @endif
            @if($kesiapan['poli_tanpa_lokasi'])<span class="ml-2 text-slate-600">{{ $kesiapan['poli_tanpa_lokasi'] }} poli belum punya Location (dibuat otomatis saat kirim)</span>@endif
        </div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Kunjungan final" :value="$ringkas->sum()" icon="layers" />
        <x-stat label="Terkirim" :value="$ringkas['terkirim'] ?? 0" icon="check" color="emerald" />
        <x-stat label="Belum / sebagian / gagal" :value="($ringkas['belum'] ?? 0) + ($ringkas['sebagian'] ?? 0) + ($ringkas['gagal'] ?? 0)" icon="alert" color="rose" :href="route('satusehat.index', ['tanggal' => $tanggal->format('Y-m-d'), 'status' => 'gagal'])" />
    </div>

    <div class="card mb-6">
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <input type="date" name="tanggal" value="{{ $tanggal->format('Y-m-d') }}" class="input w-auto" onchange="this.form.submit()">
            <select name="status" class="input w-auto" onchange="this.form.submit()"><option value="">Semua status</option>@foreach(\App\Models\Kunjungan::SS_STATUS as $k => [$l])<option value="{{ $k }}" @selected(request('status')==$k)>{{ $l }}</option>@endforeach @if(\App\Models\Outlet::aktif()->rawat_inap)<option value="berjalan" @selected(request('status')==='berjalan')>Encounter aktif (Ranap)</option>@endif</select>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Pasien</th><th>IHS pasien</th><th>Poli / dokter</th><th>Status</th><th>Resource</th><th></th></tr></thead>
                <tbody>
                @forelse($kunjungans as $k)
                    @php [$lbl, $clr] = \App\Models\Kunjungan::SS_STATUS[$k->ss_status] ?? [$k->ss_status, 'slate']; $r = $k->ss_resources ?? []; @endphp
                    <tr>
                        <td><div class="font-semibold text-slate-800">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }} · {{ $k->no_registrasi }}</div></td>
                        <td class="font-mono text-xs">{{ $k->pasien->ihs_number ?: '—' }}@unless($k->pasien->nik)<div class="font-sans text-amber-700">NIK kosong</div>@endunless</td>
                        <td>{{ $k->poli->nama }}<div class="text-xs text-slate-400">{{ $k->dokter->nama }}</div></td>
                        <td>
                            <x-badge :color="$clr">{{ $lbl }}</x-badge>
                            @if($k->ss_error)<div @class(['mt-1 max-w-xs text-xs', 'text-amber-700' => $k->ss_status === 'sebagian', 'text-rose-600' => $k->ss_status !== 'sebagian'])>{{ $k->ss_error }}</div>@endif
                            @if($k->ss_synced_at)<div class="mt-0.5 text-[11px] text-slate-400">{{ $k->ss_synced_at->format('d/m H:i') }}</div>@endif
                        </td>
                        <td class="text-xs">
                            @if($k->ss_encounter_id)
                                <div class="font-mono text-slate-500" title="Encounter">{{ \Illuminate\Support\Str::limit($k->ss_encounter_id, 13) }}</div>
                            @endif
                            @if($r)
                                <div class="text-slate-400">{{ count($r['condition'] ?? []) }} Condition · {{ count($r['observation'] ?? []) }} Observation</div>
                            @endif
                            @if(! empty($r['immunization']))
                                <div class="text-slate-400">{{ count($r['immunization']) }} Imunisasi</div>
                            @endif
                            @if(! empty($r['procedure']) || ! empty($r['medication_request']))
                                <div class="text-slate-400">{{ count($r['procedure'] ?? []) }} Procedure · {{ count($r['medication_request'] ?? []) }} Resep{{ ! empty($r['medication_dispense']) ? ' · '.count($r['medication_dispense']).' Diserahkan' : '' }}</div>
                            @endif
                        </td>
                        <td class="text-right">
                            @if($k->ss_status !== 'terkirim')
                                <form method="POST" action="{{ route('satusehat.kirim', $k) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="refresh" class="size-4" /> Kirim</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="layers" text="Tidak ada kunjungan final pada tanggal ini." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($ranaps->isNotEmpty() || \App\Models\Outlet::aktif()->rawat_inap)
        <div class="card mb-6">
            <div class="card-head flex-wrap">
                <div>
                    <div class="card-title">Rawat inap</div>
                    <span class="text-xs text-slate-400">Encounter IMP · lokasi bed · observasi CPPT · tindakan · obat · diagnosa &amp; resume pulang</span>
                </div>
                @if(isset($ringkasRanap) && $ringkasRanap->isNotEmpty())
                    <div class="flex flex-wrap gap-1.5 text-xs">
                        <x-badge color="emerald">{{ $ringkasRanap['terkirim'] ?? 0 }} Terkirim</x-badge>
                        <x-badge color="sky">{{ $ringkasRanap['berjalan'] ?? 0 }} Aktif</x-badge>
                        <x-badge color="rose">{{ ($ringkasRanap['belum'] ?? 0) + ($ringkasRanap['sebagian'] ?? 0) + ($ringkasRanap['gagal'] ?? 0) }} Belum / gagal</x-badge>
                    </div>
                @endif
            </div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Pasien</th><th>Episode</th><th>Status</th><th>Resource</th><th></th></tr></thead>
                <tbody>
                @forelse($ranaps as $ri)
                    @php $ssKey = $ri->ss_status ?? 'belum'; [$lbl, $clr] = \App\Services\SatuSehat\SatuSehatRawatInap::STATUS[$ssKey] ?? [$ssKey, 'slate']; @endphp
                    <tr>
                        <td><a href="{{ route('rawat-inap.show', $ri) }}" class="font-semibold text-slate-800 hover:text-brand-700">{{ $ri->pasien->nama }}</a><div class="text-xs text-slate-400">RM {{ $ri->pasien->no_rm }} · IHS {{ $ri->pasien->ihs_number ?: '—' }}</div></td>
                        <td class="text-xs"><div class="font-mono">{{ $ri->no_ranap }}</div><div class="text-slate-400">{{ $ri->bed?->label() ?? '—' }} · {{ \App\Models\RawatInap::STATUS[$ri->status][0] }}</div></td>
                        <td><x-badge :color="$clr">{{ $lbl }}</x-badge>
                            @if($ri->ss_error)<div @class(['mt-1 max-w-xs text-xs', 'text-amber-700' => $ri->ss_status === 'sebagian', 'text-rose-600' => $ri->ss_status !== 'sebagian'])>{{ $ri->ss_error }}</div>@endif
                            @if($ri->ss_synced_at)<div class="mt-0.5 text-[11px] text-slate-400">{{ $ri->ss_synced_at->format('d/m H:i') }}</div>@endif</td>
                        <td class="text-xs">
                            @if($ri->ss_encounter_id)<div class="font-mono text-slate-500">{{ \Illuminate\Support\Str::limit($ri->ss_encounter_id, 13) }}</div>@endif
                            <div class="text-slate-400">@foreach(\App\Services\SatuSehat\SatuSehatRawatInap::ringkas($ri->ss_resources) as $n => $j){{ $j }} {{ $n }}@if(! $loop->last) · @endif @endforeach</div>
                        </td>
                        <td class="text-right">@if($ri->ss_status !== 'terkirim')<form method="POST" action="{{ route('rawat-inap.satusehat', $ri) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="refresh" class="size-4" /> {{ $ri->ss_encounter_id ? 'Sinkron' : 'Kirim' }}</button></form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="layers" text="Tidak ada episode rawat inap aktif / pulang pada tanggal ini." /></td></tr>
                @endforelse
                </tbody></table></div>
        </div>
    @endif

    <div class="card" x-data="{ detail: null, async lihat(id) { const r = await fetch('{{ url('satusehat/log') }}/' + id, { headers: { Accept: 'application/json' } }); if (r.ok) this.detail = await r.json(); }, fmt(s) { try { return JSON.stringify(JSON.parse(s), null, 2) } catch { return s ?? '' } } }">
        <div class="card-head"><div class="card-title">Log komunikasi (30 terakhir)</div></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Waktu</th><th>Mode</th><th>Request</th><th>HTTP</th><th>Pesan</th><th class="text-right">Durasi</th><th></th></tr></thead>
                <tbody>
                @forelse($logs as $l)
                    <tr>
                        <td class="whitespace-nowrap text-xs">{{ $l->created_at->format('d/m H:i:s') }}</td>
                        <td><x-badge :color="$l->mode === 'prod' ? 'emerald' : ($l->mode === 'staging' ? 'sky' : 'amber')">{{ $l->mode }}</x-badge></td>
                        <td class="font-mono text-xs"><b>{{ $l->method }}</b> {{ \Illuminate\Support\Str::limit($l->endpoint, 60) }}@if($l->kunjungan)<div class="font-sans text-slate-400">{{ $l->kunjungan->pasien->nama }}</div>@elseif($l->rawatInap)<div class="font-sans text-slate-400">{{ $l->rawatInap->pasien->nama }} · {{ $l->rawatInap->no_ranap }}</div>@endif</td>
                        <td><x-badge :color="$l->sukses() ? 'emerald' : 'rose'">{{ $l->http_status ?? 'ERR' }}</x-badge></td>
                        <td class="max-w-xs truncate text-xs">{{ $l->message }}</td>
                        <td class="text-right text-xs text-slate-500">{{ $l->duration_ms }} ms</td>
                        <td class="text-right">@if(auth()->user()->hasRole('admin'))<button type="button" @click="lihat({{ $l->id }})" class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /></button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="file" text="Belum ada komunikasi dengan SATUSEHAT." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div x-show="detail" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @keydown.escape.window="detail=null">
            <div class="card max-h-[85vh] w-full max-w-4xl overflow-hidden" @click.outside="detail=null">
                <div class="card-head"><div class="card-title font-mono text-sm" x-text="detail && (detail.method + ' ' + detail.endpoint)"></div><button @click="detail=null" class="text-slate-400"><x-icon name="x" class="size-5" /></button></div>
                <div class="grid max-h-[70vh] gap-4 overflow-y-auto p-5 md:grid-cols-2">
                    <div><div class="label">Request (FHIR)</div><pre class="overflow-x-auto rounded-xl bg-slate-900 p-3 text-[11px] text-emerald-200" x-text="detail && fmt(detail.request)"></pre></div>
                    <div><div class="label">Respons</div><pre class="overflow-x-auto rounded-xl bg-slate-900 p-3 text-[11px] text-sky-200" x-text="detail && fmt(detail.response)"></pre></div>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
