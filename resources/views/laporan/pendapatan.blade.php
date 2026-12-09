<x-layouts.app title="Laporan Pendapatan">
    @php $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.'); @endphp
    <x-page-header title="Laporan Pendapatan" :subtitle="$dari->translatedFormat('d M Y').' – '.$sampai->translatedFormat('d M Y')" />
    <x-laporan-filter :dari="$dari" :sampai="$sampai" jenis="pendapatan" />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Total pendapatan" :value="$rp($sum->total)" icon="wallet" color="emerald" :sub="$sum->jml.' transaksi'" />
        <x-stat label="Dibayar pasien" :value="$rp($sum->total - $sum->penjamin)" icon="user" color="sky" />
        <x-stat label="Klaim penjamin" :value="$rp($sum->penjamin)" icon="shield" color="violet" />
        <x-stat label="Diskon diberikan" :value="$rp($sum->diskon)" icon="ticket" color="amber" />
    </div>

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2"><div class="card-head"><div class="card-title">Pendapatan harian</div></div><div class="card-body"><div class="h-64"><canvas id="chart"></canvas></div></div></div>
        <div class="card">
            <div class="card-head"><div class="card-title">Komposisi</div></div>
            <div class="card-body space-y-3 text-sm">
                @foreach(['Konsultasi' => $sum->konsul, 'Tindakan' => $sum->tindakan, 'Obat' => $sum->obat, 'Administrasi' => $sum->admin] as $l => $v)
                    <div><div class="flex justify-between"><span>{{ $l }}</span><b>{{ $rp($v) }}</b></div><div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand-500" style="width: {{ ($sum->konsul + $sum->tindakan + $sum->obat + $sum->admin) > 0 ? $v / ($sum->konsul + $sum->tindakan + $sum->obat + $sum->admin) * 100 : 0 }}%"></div></div></div>
                @endforeach
                <div class="border-t border-slate-100 pt-3 text-xs font-bold uppercase tracking-wider text-slate-400">Per metode</div>
                @foreach($perMetode as $m)<div class="flex justify-between"><span>{{ \App\Models\Pembayaran::METODE[$m->metode] ?? $m->metode }} <span class="text-slate-400">({{ $m->jml }})</span></span><b>{{ $rp($m->nominal) }}</b></div>@endforeach
            </div>
        </div>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Invoice</th><th>Pasien</th><th class="text-right">Total</th><th class="text-right">Penjamin</th><th class="text-right">Pasien</th><th>Metode</th></tr></thead>
            <tbody>
            @forelse($rows as $p)
                <tr>
                    <td class="whitespace-nowrap text-xs">{{ $p->created_at->format('d/m/Y H:i') }}</td>
                    <td><a href="{{ route('kasir.invoice', $p) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $p->no_invoice }}</a></td>
                    <td>{{ $p->kunjungan->pasien->nama }}</td>
                    <td class="text-right">{{ $rp($p->total) }}</td>
                    <td class="text-right text-slate-500">{{ $rp($p->ditanggung_penjamin) }}</td>
                    <td class="text-right font-semibold">{{ $rp($p->total - $p->ditanggung_penjamin) }}</td>
                    <td>{{ \App\Models\Pembayaran::METODE[$p->metode] ?? $p->metode }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty text="Tidak ada transaksi." /></td></tr>
            @endforelse
            </tbody>
        </table>
        @if($rows->hasPages())<div class="border-t border-slate-100 p-4 no-print">{{ $rows->links() }}</div>@endif
    </div>

    @push('scripts')
    <script>
    window.addEventListener('load', () => {
        const d = @js($harian);
        new Chart(document.getElementById('chart'), {
            type: 'bar',
            data: { labels: d.map(x => x.label), datasets: [{ data: d.map(x => x.value), backgroundColor: '#14b8a6', borderRadius: 6, maxBarThickness: 32 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => rupiah(c.raw) } } }, scales: { y: { beginAtZero: true, ticks: { callback: v => (v/1000) + 'rb' }, grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } } }
        });
    });
    </script>
    @endpush
</x-layouts.app>
