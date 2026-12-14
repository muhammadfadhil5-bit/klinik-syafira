<x-layouts.app title="Dashboard">
    @php $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.'); @endphp
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-medium text-brand-600">{{ now()->hour < 11 ? 'Selamat pagi' : (now()->hour < 15 ? 'Selamat siang' : (now()->hour < 18 ? 'Selamat sore' : 'Selamat malam')) }},</p>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-800">{{ auth()->user()->name }}</h1>
        </div>
        <div class="flex gap-2">
            @if(auth()->user()->hasRole('pendaftaran'))
                <a href="{{ route('pendaftaran.index') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Daftarkan Pasien</a>
            @endif
            <a href="{{ route('antrean.layar') }}" target="_blank" class="btn btn-secondary"><x-icon name="monitor" class="size-4" /> Layar Antrean</a>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Kunjungan hari ini" :value="$stats['kunjungan']" icon="clipboard" :sub="$stats['selesai'].' selesai dilayani'" />
        <x-stat label="Sedang menunggu" :value="$stats['menunggu']" icon="clock" color="amber" sub="Belum dipanggil / dipanggil" />
        <x-stat label="Pasien baru hari ini" :value="$stats['pasien_baru']" icon="user-plus" color="sky" :sub="number_format($stats['total_pasien'], 0, ',', '.').' total pasien terdaftar'" />
        <x-stat label="Pendapatan hari ini" :value="$rp($stats['pendapatan'])" icon="wallet" color="emerald" sub="Dibayar pasien" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-head">
                <div><div class="card-title">Tren kunjungan</div><div class="text-xs text-slate-400">14 hari terakhir</div></div>
            </div>
            <div class="card-body"><div class="h-64"><canvas id="trenChart"></canvas></div></div>
        </div>
        <div class="card">
            <div class="card-head"><div class="card-title">Antrean per poli</div>@if(auth()->user()->hasRole('pendaftaran', 'perawat', 'dokter'))<a href="{{ route('antrean.index') }}" class="text-xs font-semibold text-brand-600 hover:underline">Kelola →</a>@endif</div>
            <div class="divide-y divide-slate-100">
                @forelse($perPoli as $p)
                    <div class="flex items-center gap-3 px-5 py-3.5">
                        <span class="grid size-9 place-items-center rounded-lg bg-{{ $p->warna }}-100 text-sm font-extrabold text-{{ $p->warna }}-700">{{ $p->kode }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold text-slate-800">{{ $p->nama }}</div>
                            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-{{ $p->warna }}-500" style="width: {{ $p->total ? round(($p->total - $p->menunggu) / $p->total * 100) : 0 }}%"></div>
                            </div>
                        </div>
                        <div class="text-right text-xs"><b class="text-sm text-slate-800">{{ $p->menunggu }}</b><div class="text-slate-400">dari {{ $p->total }}</div></div>
                    </div>
                @empty
                    <x-empty text="Belum ada poli aktif." />
                @endforelse
            </div>
        </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-head"><div class="card-title">Kunjungan terbaru hari ini</div></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Antrean</th><th>Pasien</th><th>Poli / Dokter</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($terbaru as $k)
                        <tr>
                            <td><span class="font-mono font-bold text-slate-800">{{ $k->kode_antrian }}</span></td>
                            <td><div class="font-semibold text-slate-800">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }}</div></td>
                            <td><div>{{ $k->poli->nama }}</div><div class="text-xs text-slate-400">{{ $k->dokter->nama }}</div></td>
                            <td><x-status :k="$k" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-empty icon="clipboard" text="Belum ada kunjungan hari ini." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Diagnosa terbanyak</div><span class="text-xs text-slate-400">Bulan ini</span></div>
                <div class="card-body space-y-3">
                    @php $max = $topDiagnosa->max('total') ?: 1; @endphp
                    @forelse($topDiagnosa as $d)
                        <div>
                            <div class="flex justify-between gap-2 text-sm"><span class="truncate"><b class="font-mono text-brand-700">{{ $d->kode }}</b> {{ $d->nama }}</span><b>{{ $d->total }}</b></div>
                            <div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand-500" style="width: {{ $d->total / $max * 100 }}%"></div></div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-400">Belum ada data diagnosa.</p>
                    @endforelse
                </div>
            </div>
            <div class="card">
                <div class="card-head"><div class="card-title">Stok obat menipis</div><x-badge color="rose">{{ $stats['obat_menipis'] }}</x-badge></div>
                <div class="divide-y divide-slate-100">
                    @forelse($obatMenipis as $o)
                        <div class="flex items-center justify-between px-5 py-2.5 text-sm"><span class="truncate">{{ $o->nama }}</span><span class="font-bold text-rose-600">{{ $o->stok }} <span class="font-normal text-slate-400">{{ $o->satuan }}</span></span></div>
                    @empty
                        <p class="px-5 py-4 text-sm text-slate-400">Semua stok aman.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    window.addEventListener('load', () => {
        const data = @js($tren);
        const ctx = document.getElementById('trenChart');
        const g = ctx.getContext('2d').createLinearGradient(0, 0, 0, 250);
        g.addColorStop(0, 'rgba(13,148,136,.25)'); g.addColorStop(1, 'rgba(13,148,136,0)');
        new Chart(ctx, {
            type: 'line',
            data: { labels: data.map(d => d.label), datasets: [{ data: data.map(d => d.value), borderColor: '#0d9488', backgroundColor: g, fill: true, tension: .35, pointRadius: 3, pointBackgroundColor: '#fff', pointBorderWidth: 2, borderWidth: 2.5 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } } }
        });
    });
    </script>
    @endpush
</x-layouts.app>
