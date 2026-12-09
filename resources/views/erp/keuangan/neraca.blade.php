<x-layouts.app title="Neraca">
    <x-page-header title="Neraca" :subtitle="$label.' · per '.$per->translatedFormat('d F Y')" />
    <x-erp.filter :per="$per" :label="$label" />
    @php $seimbang = abs($nr['total_aset'] - $nr['total_pasiva']) < 0.01; @endphp
    <div class="mb-4 flex items-center gap-2 rounded-xl px-4 py-3 text-sm {{ $seimbang ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-700' }}">
        <x-icon :name="$seimbang ? 'check' : 'alert'" class="size-4" /> {{ $seimbang ? 'Neraca seimbang: total aset = kewajiban + ekuitas.' : 'Neraca tidak seimbang — periksa jurnal manual.' }}</div>
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="card"><div class="card-head"><div class="card-title">Aset</div></div><div class="card-body">
            <table class="w-full text-sm">
                @foreach($nr['aset'] as $a)<tr><td class="py-1.5"><span class="font-mono text-xs text-slate-400">{{ $a->kode }}</span> {{ $a->nama }}</td><td class="py-1.5 text-right">{{ rp($a->saldo) }}</td></tr>@endforeach
                <tr class="border-t-2 border-slate-800 font-extrabold"><td class="py-2">TOTAL ASET</td><td class="py-2 text-right">{{ rp($nr['total_aset']) }}</td></tr>
            </table></div></div>
        <div class="card"><div class="card-head"><div class="card-title">Kewajiban & Ekuitas</div></div><div class="card-body">
            <table class="w-full text-sm">
                <tr><td colspan="2" class="pb-1 text-xs font-bold uppercase text-slate-500">Kewajiban</td></tr>
                @forelse($nr['kewajiban'] as $a)<tr><td class="py-1.5"><span class="font-mono text-xs text-slate-400">{{ $a->kode }}</span> {{ $a->nama }}</td><td class="py-1.5 text-right">{{ rp($a->saldo) }}</td></tr>@empty<tr><td class="text-slate-400">—</td><td></td></tr>@endforelse
                <tr><td colspan="2" class="pb-1 pt-4 text-xs font-bold uppercase text-slate-500">Ekuitas</td></tr>
                @foreach($nr['ekuitas'] as $a)<tr><td class="py-1.5"><span class="font-mono text-xs text-slate-400">{{ $a->kode }}</span> {{ $a->nama }}</td><td class="py-1.5 text-right">{{ rp($a->saldo) }}</td></tr>@endforeach
                <tr><td class="py-1.5">Laba (rugi) berjalan</td><td class="py-1.5 text-right">{{ rp($nr['laba_berjalan']) }}</td></tr>
                <tr class="border-t-2 border-slate-800 font-extrabold"><td class="py-2">TOTAL KEWAJIBAN & EKUITAS</td><td class="py-2 text-right">{{ rp($nr['total_pasiva']) }}</td></tr>
            </table></div></div>
    </div>
</x-layouts.app>
