<x-layouts.app title="Hutang Supplier">
    <x-page-header title="Hutang Supplier" subtitle="Faktur pembelian yang belum lunas, urut jatuh tempo." />
    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Total hutang" :value="rp($pos->sum(fn ($p) => $p->sisa()))" icon="file" color="rose" :sub="$pos->count().' faktur'" />
        <x-stat label="Sudah jatuh tempo" :value="rp($pos->filter(fn ($p) => $p->jatuh_tempo?->lte(today()))->sum(fn ($p) => $p->sisa()))" icon="alert" color="amber" />
        <x-stat label="Jatuh tempo ≤ 7 hari" :value="rp($pos->filter(fn ($p) => $p->jatuh_tempo?->between(today()->addDay(), today()->addDays(7)))->sum(fn ($p) => $p->sisa()))" icon="clock" color="sky" />
    </div>
    <div class="grid gap-6 xl:grid-cols-[320px_minmax(0,1fr)]">
        <div class="card self-start"><div class="card-head"><div class="card-title">Per supplier</div></div>
            <ul class="divide-y divide-slate-100 text-sm">
                @forelse($perSupplier as $s)
                    <li><a href="{{ route('erp.hutang', ['supplier_id' => $s['supplier']->id]) }}" @class(['flex justify-between px-5 py-3 hover:bg-slate-50', 'bg-brand-50' => request('supplier_id') == $s['supplier']->id])>
                        <span>{{ $s['supplier']->nama }}<span class="block text-xs text-slate-400">{{ $s['jml'] }} faktur</span></span>
                        <span class="text-right font-semibold">{{ rp($s['sisa']) }}@if($s['jatuh_tempo'])<span class="block text-xs text-rose-600">{{ rp($s['jatuh_tempo']) }} jatuh tempo</span>@endif</span></a></li>
                @empty<li class="px-5 py-6 text-center text-slate-400">Tidak ada hutang.</li>@endforelse
            </ul>
            @if(request('supplier_id'))<div class="border-t border-slate-100 p-3"><a href="{{ route('erp.hutang') }}" class="btn btn-ghost btn-sm">Tampilkan semua</a></div>@endif
        </div>
        <div class="card overflow-x-auto"><table class="table">
            <thead><tr><th>No. PO / Faktur</th><th>Supplier</th><th>Jatuh tempo</th><th class="text-right">Total</th><th class="text-right">Dibayar</th><th class="text-right">Sisa</th><th></th></tr></thead>
            <tbody>
            @forelse($pos as $p)
                <tr><td><span class="font-mono text-sm font-semibold">{{ $p->no_po }}</span><div class="text-xs text-slate-400">{{ $p->no_faktur }}</div></td>
                    <td>{{ $p->supplier->nama }}</td>
                    <td>{{ $p->jatuh_tempo?->translatedFormat('d M Y') }}
                        @if($p->jatuh_tempo?->lt(today()))<x-badge color="rose">lewat {{ (int) $p->jatuh_tempo->diffInDays(today()) }} hari</x-badge>@elseif($p->jatuh_tempo?->isToday())<x-badge color="amber">hari ini</x-badge>@endif</td>
                    <td class="text-right">{{ rp($p->total) }}</td><td class="text-right">{{ rp($p->dibayar) }}</td><td class="text-right font-bold">{{ rp($p->sisa()) }}</td>
                    <td class="text-right"><a href="{{ route('erp.pembelian.show', $p) }}" class="btn btn-secondary btn-sm">{{ auth()->user()->hasRole('keuangan') ? 'Bayar' : 'Lihat' }}</a></td></tr>
            @empty
                <tr><td colspan="7"><x-empty icon="check" text="Semua hutang supplier lunas." /></td></tr>
            @endforelse
            </tbody></table></div>
    </div>
</x-layouts.app>
