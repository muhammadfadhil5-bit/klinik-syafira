<x-layouts.app title="Laba Rugi">
    <x-page-header title="Laporan Laba Rugi" :subtitle="$label.' · '.$dari->translatedFormat('d M Y').' – '.$sampai->translatedFormat('d M Y')" />
    <x-erp.filter :dari="$dari" :sampai="$sampai" :label="$label" />
    <div class="card mx-auto max-w-3xl">
        <div class="card-body">
            <h2 class="text-center text-lg font-extrabold text-slate-800">LAPORAN LABA RUGI</h2>
            <p class="text-center text-sm text-slate-500">{{ $label }} · {{ $dari->translatedFormat('d F Y') }} s.d. {{ $sampai->translatedFormat('d F Y') }}</p>
            @foreach([['Pendapatan', $lr['pendapatan'], $lr['total_pendapatan']], ['Beban', $lr['beban'], $lr['total_beban']]] as [$judul, $rows, $total])
                <h3 class="mt-6 border-b border-slate-200 pb-1 text-sm font-bold uppercase tracking-wide text-slate-500">{{ $judul }}</h3>
                <table class="w-full text-sm">
                    @forelse($rows as $a)
                        <tr><td class="py-1.5"><span class="font-mono text-xs text-slate-400">{{ $a->kode }}</span> {{ $a->nama }}</td><td class="py-1.5 text-right">{{ rp($a->saldo) }}</td></tr>
                    @empty
                        <tr><td class="py-1.5 text-slate-400">—</td><td></td></tr>
                    @endforelse
                    <tr class="border-t border-slate-200 font-bold"><td class="py-2">Total {{ strtolower($judul) }}</td><td class="py-2 text-right">{{ rp($total) }}</td></tr>
                </table>
            @endforeach
            <div @class(['mt-6 flex justify-between rounded-xl px-4 py-3 text-lg font-extrabold', 'bg-emerald-50 text-emerald-800' => $lr['laba'] >= 0, 'bg-rose-50 text-rose-700' => $lr['laba'] < 0])>
                <span>{{ $lr['laba'] >= 0 ? 'LABA BERSIH' : 'RUGI BERSIH' }}</span><span>{{ rp($lr['laba']) }}</span></div>
        </div>
    </div>
</x-layouts.app>
