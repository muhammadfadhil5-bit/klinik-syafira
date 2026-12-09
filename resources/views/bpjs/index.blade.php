<x-layouts.app title="Bridging BPJS">
    @php $mode = $client->mode(); @endphp
    <x-page-header title="Bridging BPJS — PCare" subtitle="Status pendaftaran & kunjungan pasien BPJS yang dikirim ke PCare.">
        <x-slot:actions>
            <a href="{{ route('bpjs.antrean') }}" class="btn btn-secondary"><x-icon name="ticket" class="size-4" /> Antrean Online</a>
            @if(auth()->user()->hasRole('admin'))
                <a href="{{ route('bpjs.referensi') }}" class="btn btn-secondary"><x-icon name="database" class="size-4" /> Referensi & Pemetaan</a>
            @endif
            <form method="POST" action="{{ route('bpjs.sinkron-semua', ['tanggal' => $tanggal->format('Y-m-d')]) }}">@csrf
                <button class="btn btn-primary"><x-icon name="refresh" class="size-4" /> Kirim ulang yang gagal</button>
            </form>
        </x-slot:actions>
    </x-page-header>

    <div @class(['mb-6 flex flex-wrap items-center gap-3 rounded-xl px-4 py-3 text-sm ring-1',
        'bg-amber-50 text-amber-900 ring-amber-200' => $mode === 'simulasi',
        'bg-sky-50 text-sky-900 ring-sky-200' => $mode === 'dev',
        'bg-emerald-50 text-emerald-900 ring-emerald-200' => $mode === 'prod'])>
        <x-icon name="info" class="size-4 shrink-0" />
        @if($mode === 'simulasi')
            <span><b>Mode SIMULASI</b> — tidak terhubung ke BPJS; respons dibuat lokal untuk uji coba. Ubah <code class="rounded bg-white/70 px-1">BPJS_MODE</code> di <code class="rounded bg-white/70 px-1">.env</code> ke <b>dev</b> atau <b>prod</b> setelah kredensial bridging diterima dari BPJS.</span>
        @else
            <span><b>Mode {{ strtoupper($mode) }}</b> — {{ $client->baseUrl() }} @unless($client->configured())<b class="text-rose-700">· Kredensial belum lengkap di .env</b>@endunless</span>
        @endif
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Kunjungan BPJS" :value="$ringkas->sum()" icon="shield" />
        <x-stat label="Kunjungan terkirim" :value="$ringkas['terkirim'] ?? 0" icon="check" color="emerald" />
        <x-stat label="Terdaftar (belum dilayani)" :value="($ringkas['terdaftar'] ?? 0) + ($ringkas['belum'] ?? 0)" icon="clock" color="sky" />
        <x-stat label="Gagal" :value="($ringkas['gagal_daftar'] ?? 0) + ($ringkas['gagal_kirim'] ?? 0)" icon="alert" color="rose" :href="route('bpjs.index', ['tanggal' => $tanggal->format('Y-m-d'), 'status' => 'gagal_kirim'])" />
    </div>

    <div class="card mb-6">
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <input type="date" name="tanggal" value="{{ $tanggal->format('Y-m-d') }}" class="input w-auto" onchange="this.form.submit()">
            <select name="status" class="input w-auto" onchange="this.form.submit()"><option value="">Semua status</option>@foreach(\App\Models\Kunjungan::BPJS_STATUS as $k => [$l])<option value="{{ $k }}" @selected(request('status')==$k)>{{ $l }}</option>@endforeach</select>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Pasien</th><th>No. Kartu</th><th>Poli</th><th>Pelayanan</th><th>Status PCare</th><th>No. Urut / Kunjungan</th><th></th></tr></thead>
                <tbody>
                @forelse($kunjungans as $k)
                    @php [$lbl, $clr] = \App\Models\Kunjungan::BPJS_STATUS[$k->bpjs_status] ?? [$k->bpjs_status, 'slate']; @endphp
                    <tr>
                        <td><div class="font-semibold text-slate-800">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }} · {{ $k->kode_antrian }}</div></td>
                        <td class="font-mono text-xs">{{ $k->pasien->no_kartu ?: '—' }}</td>
                        <td>{{ $k->poli->nama }}<div class="font-mono text-[11px] text-slate-400">{{ $k->poli->kd_poli_bpjs ?: 'kode BPJS kosong' }}</div></td>
                        <td><x-status :k="$k" /></td>
                        <td>
                            <x-badge :color="$clr">{{ $lbl }}</x-badge>
                            @if($k->bpjs_error)<div class="mt-1 max-w-xs text-xs text-rose-600">{{ $k->bpjs_error }}</div>@endif
                            @if($k->bpjs_synced_at)<div class="mt-0.5 text-[11px] text-slate-400">{{ $k->bpjs_synced_at->format('H:i') }}</div>@endif
                        </td>
                        <td class="font-mono text-xs">{{ $k->bpjs_no_urut ?: '—' }}@if($k->bpjs_no_kunjungan)<div class="text-slate-400">{{ $k->bpjs_no_kunjungan }}</div>@endif</td>
                        <td class="text-right">
                            @if(in_array($k->bpjs_status, ['belum', 'gagal_daftar', 'gagal_kirim']) || ($k->bpjs_status === 'terdaftar' && in_array($k->status, ['kasir', 'farmasi', 'selesai'])) || ($k->status === 'batal' && $k->bpjs_status !== 'dibatalkan'))
                                <form method="POST" action="{{ route('bpjs.sinkron', $k) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="refresh" class="size-4" /> Kirim</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="shield" text="Tidak ada kunjungan BPJS pada tanggal ini." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" x-data="{ detail: null, async lihat(id) { const r = await fetch('{{ url('bpjs/log') }}/' + id, { headers: { Accept: 'application/json' } }); if (r.ok) this.detail = await r.json(); } }">
        <div class="card-head"><div class="card-title">Log komunikasi (30 terakhir)</div></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Waktu</th><th>Mode</th><th>Request</th><th>Kode</th><th>Pesan</th><th class="text-right">Durasi</th><th></th></tr></thead>
                <tbody>
                @forelse($logs as $l)
                    <tr>
                        <td class="whitespace-nowrap text-xs">{{ $l->created_at->format('d/m H:i:s') }}</td>
                        <td><x-badge :color="$l->mode === 'prod' ? 'emerald' : ($l->mode === 'dev' ? 'sky' : 'amber')">{{ $l->mode }}</x-badge></td>
                        <td class="font-mono text-xs"><b>{{ $l->method }}</b> {{ $l->endpoint }}@if($l->kunjungan)<div class="font-sans text-slate-400">{{ $l->kunjungan->pasien->nama }}</div>@endif</td>
                        <td><x-badge :color="$l->sukses() ? 'emerald' : 'rose'">{{ $l->meta_code ?? 'ERR' }}</x-badge></td>
                        <td class="max-w-xs truncate text-xs">{{ $l->message }}</td>
                        <td class="text-right text-xs text-slate-500">{{ $l->duration_ms }} ms</td>
                        <td class="text-right">@if(auth()->user()->hasRole('admin'))<button type="button" @click="lihat({{ $l->id }})" class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /></button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="file" text="Belum ada komunikasi dengan BPJS." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div x-show="detail" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @keydown.escape.window="detail=null">
            <div class="card max-h-[85vh] w-full max-w-3xl overflow-hidden" @click.outside="detail=null">
                <div class="card-head"><div class="card-title font-mono text-sm" x-text="detail && (detail.method + ' ' + detail.endpoint)"></div><button @click="detail=null" class="text-slate-400"><x-icon name="x" class="size-5" /></button></div>
                <div class="grid max-h-[70vh] gap-4 overflow-y-auto p-5 md:grid-cols-2">
                    <div><div class="label">Request</div><pre class="overflow-x-auto rounded-xl bg-slate-900 p-3 text-[11px] text-emerald-200" x-text="detail && JSON.stringify(detail.request, null, 2)"></pre></div>
                    <div><div class="label">Respons (sudah didekripsi)</div><pre class="overflow-x-auto rounded-xl bg-slate-900 p-3 text-[11px] text-sky-200" x-text="detail && (() => { try { return JSON.stringify(JSON.parse(detail.response), null, 2) } catch { return detail.response } })()"></pre></div>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
