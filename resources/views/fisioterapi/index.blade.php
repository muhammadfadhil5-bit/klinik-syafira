<x-layouts.app title="Fisioterapi">
    <x-page-header title="Fisioterapi" subtitle="Program terapi per pasien; setiap sesi yang dicatat langsung masuk antrean kasir.">
        <x-slot:actions><a href="{{ route('fisioterapi.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Program baru</a></x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Program berjalan" :value="$rekap['aktif']" icon="activity" color="emerald" />
        <x-stat label="Sesi hari ini" :value="$rekap['sesi_hari_ini']" icon="calendar" color="sky" />
        <x-stat label="Sesi bulan ini" :value="$rekap['sesi_bulan_ini']" icon="chart" color="indigo" />
        <x-stat label="Perlu evaluasi" :value="$rekap['evaluasi']" icon="alert" color="amber" sub="Rencana sesi sudah tercapai" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                    @foreach(['aktif' => 'Program berjalan', 'selesai' => 'Selesai 60 hari terakhir'] as $kode => $l)
                        <a href="{{ route('fisioterapi.index', ['tab' => $kode]) }}" @class(['rounded-lg px-3 py-1.5', 'bg-white text-brand-700 shadow-sm' => $tab === $kode, 'text-slate-500' => $tab !== $kode])>{{ $l }}</a>
                    @endforeach
                </div>
                <form class="ml-auto"><input type="hidden" name="tab" value="{{ $tab }}"><input name="q" value="{{ request('q') }}" class="input py-1.5" placeholder="Cari pasien…"></form>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Pasien</th><th>Diagnosa</th><th>Sesi</th><th>Nyeri (VAS)</th><th>Terakhir</th><th></th></tr></thead>
                    <tbody>
                    @forelse($program as $p)
                        @php $n = $p->sesis->count(); $akhir = $p->sesis->last(); @endphp
                        <tr>
                            <td><div class="font-semibold">{{ $p->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $p->pasien->no_rm }} · {{ $p->pasien->umur }}</div></td>
                            <td class="max-w-xs text-sm">{{ \Illuminate\Support\Str::limit($p->diagnosa_medis, 60) }}<div class="text-xs text-slate-400">{{ $p->dokter->nama }}</div></td>
                            <td class="text-sm">
                                <div class="font-semibold">{{ $n }} / {{ $p->rencana_sesi }}</div>
                                <div class="mt-1 h-1.5 w-20 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, round($n / max(1, $p->rencana_sesi) * 100)) }}%"></div></div>
                                @if($p->perluEvaluasi())<div class="mt-1 text-[11px] font-semibold text-amber-600">Perlu evaluasi</div>@endif
                            </td>
                            <td class="text-sm">{{ $p->vas_awal ?? '—' }} → <b>{{ $p->vasTerakhir() ?? '—' }}</b>
                                @if(($d = $p->perbaikanVas()) !== null && $d !== 0)<div @class(['text-xs font-semibold', 'text-emerald-600' => $d > 0, 'text-rose-600' => $d < 0])>{{ $d > 0 ? '↓ '.$d : '↑ '.abs($d) }}</div>@endif</td>
                            <td class="text-sm">{{ $akhir?->waktu->format('d/m') ?? '—' }}@unless($p->status === 'aktif')<div><x-badge :color="$p->statusWarna()">{{ $p->statusLabel() }}</x-badge></div>@endunless</td>
                            <td class="text-right"><a href="{{ route('fisioterapi.show', $p) }}" class="btn btn-primary btn-sm">{{ $p->status === 'aktif' && auth()->user()->hasRole('fisioterapis') ? 'Sesi' : 'Lihat' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="activity" text="Belum ada program fisioterapi." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card">
            <div class="card-head"><div class="card-title">Sesi hari ini</div></div>
            <div class="divide-y divide-slate-100">
                @forelse($sesiHariIni as $s)
                    <a href="{{ route('fisioterapi.show', $s->fisio_program_id) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                        <div class="min-w-0 flex-1"><div class="truncate text-sm font-semibold">{{ $s->program->pasien->nama }}</div><div class="text-xs text-slate-400">Sesi {{ $s->sesi_ke }} · {{ $s->waktu->format('H:i') }}</div></div>
                        <x-status :k="$s->kunjungan" />
                    </a>
                @empty
                    <p class="px-5 py-4 text-sm text-slate-400">Belum ada sesi hari ini.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
