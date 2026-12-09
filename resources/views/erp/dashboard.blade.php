<x-layouts.app title="Dashboard ERP">
    <x-page-header title="Dashboard Eksekutif" :subtitle="$label.' · '.$dari->translatedFormat('d M Y').' – '.$sampai->translatedFormat('d M Y')" />
    <x-erp.filter :dari="$dari" :sampai="$sampai" />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Pendapatan" :value="rp($lr['total_pendapatan'])" icon="wallet" color="emerald" sub="Diakui dari kasir (akrual)" />
        <x-stat label="Beban" :value="rp($lr['total_beban'])" icon="bar" color="rose" sub="HPP, gaji, jasa medis, penyusutan" />
        <x-stat label="Laba bersih" :value="rp($lr['laba'])" icon="chart" :color="$lr['laba'] >= 0 ? 'brand' : 'rose'"
                :sub="$lr['total_pendapatan'] > 0 ? 'Margin '.number_format($lr['laba'] / $lr['total_pendapatan'] * 100, 1, ',', '.').'%' : null" />
        <x-stat label="Kas & bank" :value="rp($kas)" icon="shield" color="sky" :sub="'Per '.$sampai->translatedFormat('d M Y')" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-head"><div class="card-title">Penerimaan harian</div></div>
            <div class="card-body"><div class="h-64"><canvas id="erpChart"></canvas></div></div>
        </div>
        <div class="card">
            <div class="card-head"><div class="card-title">Perlu perhatian</div></div>
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach([
                    ['Hutang jatuh tempo ≤ 7 hari', $peringatan['hutang_jatuh_tempo'], 'erp.hutang', 'rose'],
                    ['Obat di bawah stok minimum', $peringatan['obat_menipis'], 'erp.pembelian.index', 'amber'],
                    ['Obat kedaluwarsa ≤ 3 bulan', $peringatan['obat_kedaluwarsa'], 'erp.pembelian.index', 'amber'],
                    ['STR/SIP pegawai berakhir ≤ 90 hari', $peringatan['izin_pegawai'], 'erp.sdm.pegawai', 'violet'],
                    ['Aset rusak / dalam perbaikan', $peringatan['aset_rusak'], 'erp.aset.index', 'slate'],
                ] as [$l, $n, $r, $c])
                    <li class="flex items-center justify-between px-5 py-3">
                        <span>{{ $l }}</span>
                        @if($n > 0 && auth()->user()->hasRole('keuangan'))<a href="{{ route($r) }}"><x-badge :color="$c">{{ $n }}</x-badge></a>
                        @else<x-badge :color="$n > 0 ? $c : 'emerald'">{{ $n ?: 'Aman' }}</x-badge>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="card mt-6">
        <div class="card-head"><div class="card-title">Kinerja per outlet</div><span class="text-xs text-slate-500">Pilih "Konsolidasi semua outlet" untuk membandingkan</span></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Outlet</th><th class="text-right">Kunjungan</th><th class="text-right">Pendapatan</th><th class="text-right">Beban</th><th class="text-right">Laba</th><th class="text-right">Piutang</th><th class="text-right">Hutang</th><th class="text-right">Persediaan</th></tr></thead>
                <tbody>
                @foreach($perOutlet as $r)
                    <tr>
                        <td><span class="font-mono font-bold text-brand-700">{{ $r['outlet']->kode }}</span> {{ $r['outlet']->nama }}<div class="text-xs text-slate-400">{{ $r['outlet']->profilLayanan() }} · {{ $r['outlet']->layananLabel() }}</div></td>
                        <td class="text-right">{{ number_format($r['kunjungan'], 0, ',', '.') }}</td>
                        <td class="text-right">{{ rp($r['pendapatan']) }}</td>
                        <td class="text-right">{{ rp($r['beban']) }}</td>
                        <td @class(['text-right font-bold', 'text-emerald-700' => $r['laba'] >= 0, 'text-rose-600' => $r['laba'] < 0])>{{ rp($r['laba']) }}</td>
                        <td class="text-right">{{ rp($r['piutang']) }}</td>
                        <td class="text-right">{{ rp($r['hutang']) }}</td>
                        <td class="text-right">{{ rp($r['persediaan']) }}</td>
                    </tr>
                @endforeach
                </tbody>
                @if($perOutlet->count() > 1)
                    <tfoot><tr class="border-t-2 border-slate-200 font-bold"><td class="px-4 py-3">Total</td>
                        @foreach(['kunjungan', 'pendapatan', 'beban', 'laba', 'piutang', 'hutang', 'persediaan'] as $k)
                            <td class="px-4 py-3 text-right">{{ $k === 'kunjungan' ? number_format($perOutlet->sum($k), 0, ',', '.') : rp($perOutlet->sum($k)) }}</td>
                        @endforeach</tr></tfoot>
                @endif
            </table>
        </div>
    </div>

    @push('scripts')
    <script>
    window.addEventListener('load', () => {
        new Chart(document.getElementById('erpChart'), {
            type: 'bar',
            data: { labels: @js($harian->keys()->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('d M'))->values()),
                datasets: [{ label: 'Penerimaan', data: @js($harian->values()->map(fn ($v) => (float) $v)), backgroundColor: '#14b8a6', borderRadius: 6 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => rupiah(c.raw) } } },
                scales: { y: { ticks: { callback: (v) => rupiah(v) } }, x: { grid: { display: false } } } },
        });
    });
    </script>
    @endpush
</x-layouts.app>
