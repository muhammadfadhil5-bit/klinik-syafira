<x-layouts.app :title="'RME '.$pasien->nama">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <a href="{{ route('rekam-medis.index') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Rekam Medis</a>
        <div class="flex flex-wrap gap-2">
            @if(\App\Models\Outlet::aktif()->modul('satusehat') && auth()->user()->hasRole('perawat', 'bidan', 'dokter'))
            <a href="{{ route('ssrme.index', $pasien) }}" class="btn btn-secondary" title="SATUSEHAT Rekam Medis: riwayat pasien dari seluruh fasyankes (perlu persetujuan pasien)"><x-icon name="shield" class="size-4" /> RME Nasional</a>
        @endif
            <a href="{{ route('pasien.show', $pasien) }}" class="btn btn-secondary"><x-icon name="user" class="size-4" /> Data Pasien</a>
            <a href="{{ route('rekam-medis.resume', $pasien) }}" target="_blank" class="btn btn-primary"><x-icon name="printer" class="size-4" /> Cetak Resume Medis</a>
        </div>
    </div>

    {{-- Identitas + peringatan klinis --}}
    <div class="card mb-6 p-5">
        <div class="flex flex-wrap items-center gap-5">
            <span class="grid size-14 place-items-center rounded-2xl bg-brand-50 text-xl font-extrabold text-brand-700">{{ mb_substr($pasien->nama, 0, 1) }}</span>
            <div class="min-w-48 flex-1">
                <h1 class="text-xl font-extrabold text-slate-800">{{ $pasien->nama }}</h1>
                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                    <span>RM <b class="font-mono text-slate-700">{{ $pasien->no_rm }}</b></span>
                    <span>{{ $pasien->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ $pasien->umur }}</span>
                    <span>Lahir {{ $pasien->tanggal_lahir?->translatedFormat('d M Y') ?? 'belum diisi' }}</span>
                    <span>Gol. darah {{ $pasien->golongan_darah ?: '-' }}</span>
                    <span>{{ $pasien->penjamin?->nama }}@if($pasien->no_kartu) · {{ $pasien->no_kartu }}@endif</span>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <div class="rounded-xl px-4 py-2.5 text-sm font-semibold ring-1 {{ $pasien->alergi_lengkap ? 'bg-rose-50 text-rose-700 ring-rose-200' : 'bg-slate-50 text-slate-500 ring-slate-200' }}">
                    <x-icon name="alert" class="inline size-4" /> Alergi: {{ $pasien->alergi_lengkap ?: 'tidak ada' }}
                </div>
            </div>
        </div>
        @if($pasien->riwayat_penyakit || $pasien->riwayat_keluarga)
            <div class="mt-4 grid gap-3 border-t border-slate-100 pt-4 text-sm md:grid-cols-2">
                <div><div class="text-xs font-semibold uppercase tracking-wide text-slate-400">Riwayat penyakit dahulu</div><div class="mt-0.5 text-slate-700">{{ $pasien->riwayat_penyakit ?: '-' }}</div></div>
                <div><div class="text-xs font-semibold uppercase tracking-wide text-slate-400">Riwayat penyakit keluarga</div><div class="mt-0.5 text-slate-700">{{ $pasien->riwayat_keluarga ?: '-' }}</div></div>
            </div>
        @endif
    </div>

    @if($pasien->no_rm_lama)
        <div class="mb-6 flex flex-wrap gap-2">
            <a href="{{ route('rekam-medis.pasien', $pasien) }}" class="btn {{ $tabArsip ? 'btn-secondary' : 'btn-primary' }}">Rekam medis</a>
            <a href="{{ route('rekam-medis.pasien', [$pasien, 'tab' => 'arsip']) }}" class="btn {{ $tabArsip ? 'btn-primary' : 'btn-secondary' }}">Riwayat sebelum 2021</a>
        </div>
    @endif

    @if($tabArsip)
        @include('rekam-medis.partials.arsip')
    @else
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Total kunjungan" :value="$kunjungans->count()" icon="clipboard" :sub="$kunjungans->last() ? 'sejak '.$kunjungans->last()->tanggal->translatedFormat('M Y') : null" />
        <x-stat label="Kunjungan terakhir" :value="$kunjungans->first()?->tanggal->translatedFormat('d M Y') ?? '—'" icon="calendar" color="sky" :sub="$kunjungans->first()?->poli->nama" />
        <x-stat label="Tekanan darah terakhir" :value="$terakhir?->tekanan_darah ?? '—'" icon="heart" color="rose" :sub="$terakhir ? 'mmHg' : null" />
        <x-stat label="BB / IMT terakhir" :value="$terakhir?->berat_badan ? rtrim(rtrim($terakhir->berat_badan, '0'), '.').' kg' : '—'" icon="activity" color="emerald" :sub="$terakhir?->imt ? 'IMT '.$terakhir->imt : null" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Daftar masalah / diagnosa</div><x-badge color="brand">{{ $masalah->count() }}</x-badge></div>
                <div class="divide-y divide-slate-100">
                    @forelse($masalah as $m)
                        <div class="flex items-start justify-between gap-3 px-5 py-2.5 text-sm">
                            <div><b class="font-mono text-brand-700">{{ $m['icd']->kode }}</b> {{ $m['icd']->nama }}
                                <div class="text-xs text-slate-400">{{ $m['pertama']->format('d/m/Y') }}@if($m['kali'] > 1) – {{ $m['terakhir']->format('d/m/Y') }}@endif</div></div>
                            <span class="shrink-0 rounded-lg bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">{{ $m['kali'] }}×</span>
                        </div>
                    @empty
                        <p class="px-5 py-4 text-sm text-slate-400">Belum ada diagnosa.</p>
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Riwayat pengobatan</div></div>
                <div class="divide-y divide-slate-100">
                    @forelse($obat as $o)
                        <div class="px-5 py-2.5 text-sm">
                            <div class="flex justify-between gap-2"><span class="font-semibold text-slate-700">{{ $o['obat']->nama }}</span><span class="text-xs text-slate-400">{{ $o['terakhir']->format('d/m/Y') }}</span></div>
                            <div class="text-xs text-slate-500">{{ $o['aturan'] }} · diresepkan {{ $o['kali'] }}×</div>
                        </div>
                    @empty
                        <p class="px-5 py-4 text-sm text-slate-400">Belum ada resep.</p>
                    @endforelse
                </div>
            </div>

            @if($vital->count() > 1)
            <div class="card">
                <div class="card-head"><div class="card-title">Tren tanda vital</div></div>
                <div class="card-body"><div class="h-56"><canvas id="chartVital"></canvas></div></div>
            </div>
            @endif

            @if($akses->isNotEmpty())
            <div class="card">
                <div class="card-head"><div class="card-title">Jejak akses</div><span class="text-xs text-slate-400">admin</span></div>
                <div class="max-h-72 divide-y divide-slate-100 overflow-y-auto">
                    @foreach($akses as $a)
                        @php [$al, $ac] = \App\Models\RmeAkses::AKSI[$a->aksi] ?? [$a->aksi, 'slate']; @endphp
                        <div class="flex items-center justify-between gap-2 px-5 py-2 text-xs">
                            <div><b class="text-slate-700">{{ $a->user->name }}</b> <x-badge :color="$ac">{{ $al }}</x-badge>@if($a->kunjungan) <span class="text-slate-400">{{ $a->kunjungan->no_registrasi }}</span>@endif</div>
                            <span class="shrink-0 text-slate-400">{{ $a->created_at->format('d/m H:i') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Timeline episode --}}
        <div class="xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Catatan perkembangan (SOAP)</div><span class="text-xs text-slate-400">terbaru di atas</span></div>
                <div class="divide-y divide-slate-100">
                    @forelse($kunjungans as $k)
                        @php $pm = $k->pemeriksaan; @endphp
                        <div class="p-5" x-data="{ open: {{ $loop->first ? 'true' : 'false' }} }">
                            <button type="button" @click="open=!open" class="flex w-full flex-wrap items-center gap-2 text-left">
                                <span class="size-2.5 rounded-full bg-{{ $k->poli->warna }}-500"></span>
                                <span class="font-bold text-slate-800">{{ $k->tanggal->translatedFormat('d F Y') }}</span>
                                <x-badge :color="$k->poli->warna">{{ $k->poli->nama }}</x-badge>
                                <span class="text-xs text-slate-500">{{ $k->dokter->nama }}</span>
                                @if($pm?->isFinal())<x-badge color="emerald">Final</x-badge>@elseif($pm)<x-badge color="amber">Draf</x-badge>@else<x-status :k="$k" />@endif
                                @if($k->ss_status === 'terkirim')<x-badge color="sky">SATUSEHAT</x-badge>@endif
                                @if($pm?->addendums->isNotEmpty())<x-badge color="violet">{{ $pm->addendums->count() }} addendum</x-badge>@endif
                                <x-icon name="chevron-down" class="ml-auto size-4 text-slate-400 transition" ::class="open && 'rotate-180'" />
                            </button>
                            <div class="mt-1 pl-4.5 text-sm text-slate-600">
                                @foreach($k->diagnosas as $d)<span class="mr-2"><b class="font-mono text-brand-700">{{ $d->icd10->kode }}</b> {{ $d->icd10->nama }}</span>@endforeach
                            </div>
                            <div x-show="open" x-transition x-cloak class="mt-3 pl-4.5">
                                @if($pm)
                                    <div class="mb-3 flex flex-wrap gap-1.5 text-xs">
                                        @foreach(['TD' => [$pm->tekanan_darah, 'mmHg'], 'Nadi' => [$pm->nadi, 'x/m'], 'Suhu' => [$pm->suhu, '°C'], 'RR' => [$pm->respirasi, 'x/m'], 'SpO₂' => [$pm->spo2, '%'], 'BB' => [$pm->berat_badan, 'kg'], 'IMT' => [$pm->imt, '']] as $lbl => [$v, $s])
                                            @if($v !== null && $v !== '')<span class="rounded-lg bg-slate-100 px-2 py-1"><span class="text-slate-500">{{ $lbl }}</span> <b>{{ $v }}</b> {{ $s }}</span>@endif
                                        @endforeach
                                    </div>
                                    <dl class="grid gap-2 text-sm md:grid-cols-2">
                                        @foreach(['S' => $pm->subjektif, 'O' => $pm->objektif, 'A' => $pm->asesmen, 'P' => $pm->plan] as $lbl => $v)
                                            <div class="rounded-xl bg-slate-50 px-3 py-2"><dt class="text-xs font-bold text-slate-400">{{ $lbl }}</dt><dd class="whitespace-pre-line text-slate-700">{{ $v ?: '-' }}</dd></div>
                                        @endforeach
                                    </dl>
                                    @if($k->imunisasis->isNotEmpty())<div class="mt-2 text-sm"><span class="text-slate-500">Imunisasi:</span> {{ $k->imunisasis->map(fn ($i) => $i->vaksin->nama.' dosis '.$i->dosis_ke.' (batch '.$i->no_batch.')')->join('; ') }}</div>@endif
                                    @if($k->tindakans->isNotEmpty())<div class="mt-2 text-sm"><span class="text-slate-500">Tindakan:</span> {{ $k->tindakans->map(fn ($t) => $t->tindakan->nama.($t->qty > 1 ? ' ×'.$t->qty : ''))->join(', ') }}</div>@endif
                                    @if($k->resep)<div class="mt-1 text-sm"><span class="text-slate-500">Resep:</span> {{ $k->resep->items->map(fn ($i) => $i->obat->nama.' '.$i->qty.' ('.$i->aturan_pakai.')')->join('; ') }}</div>@endif
                                    <div class="mt-1 text-sm"><span class="text-slate-500">Tindak lanjut:</span> {{ ucfirst($pm->tindak_lanjut) }}@if($pm->tanggal_kontrol) — kontrol {{ $pm->tanggal_kontrol->format('d/m/Y') }}@endif
                                        @if($k->rujukan) — dirujuk ke {{ $k->rujukan->tujuanLabel() }}, {{ $k->rujukan->nm_ppk }}@endif</div>
                                    @foreach($pm->addendums as $ad)
                                        <div class="mt-2 rounded-xl bg-violet-50 px-3 py-2 text-sm ring-1 ring-violet-100">
                                            <div class="text-xs text-violet-700"><b>Addendum</b> · {{ $ad->user->name }} · {{ $ad->created_at->format('d/m/Y H:i') }} · alasan: {{ $ad->alasan }}</div>
                                            <div class="whitespace-pre-line text-slate-700">{{ $ad->isi }}</div>
                                        </div>
                                    @endforeach
                                    <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-slate-400">
                                        @if($pm->isFinal())<span><x-icon name="shield" class="inline size-3.5" /> Ditandatangani {{ $pm->finalOleh?->name }} · {{ $pm->final_at->format('d/m/Y H:i') }}</span>@endif
                                        <a href="{{ route('rekam-medis.show', $k) }}" target="_blank" class="font-semibold text-brand-600 hover:underline">Resume kunjungan</a>
                                    </div>
                                @else
                                    <p class="text-sm text-slate-400">Belum ada catatan pemeriksaan.@if($k->keluhan) Keluhan: {{ $k->keluhan }}@endif</p>
                                @endif
                            </div>
                        </div>
                    @empty
                        <x-empty icon="clipboard" text="Pasien belum pernah berkunjung." />
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @endif

    @if(! $tabArsip && $vital->count() > 1)
    @push('scripts')
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const v = @js($vital);
        new Chart(document.getElementById('chartVital'), {
            type: 'line',
            data: { labels: v.map(d => d.tgl), datasets: [
                { label: 'Sistol', data: v.map(d => d.sistol), borderColor: '#e11d48', backgroundColor: '#e11d48', tension: .3, spanGaps: true },
                { label: 'Diastol', data: v.map(d => d.diastol), borderColor: '#fb7185', backgroundColor: '#fb7185', tension: .3, spanGaps: true },
                { label: 'Nadi', data: v.map(d => d.nadi), borderColor: '#0d9488', backgroundColor: '#0d9488', tension: .3, spanGaps: true, borderDash: [4, 3] },
            ] },
            options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } }, scales: { y: { grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } } }
        });
    });
    </script>
    @endpush
    @endif
</x-layouts.app>
