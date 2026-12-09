<x-layouts.app title="Pembelian">
    <x-page-header title="Pembelian Obat & BHP" subtitle="Pesanan pembelian (PO) → penerimaan barang → hutang supplier.">
        @if(auth()->user()->hasRole('purchasing', 'apoteker'))
            <x-slot:actions><a href="{{ route('erp.pembelian.create', ['saran' => 1]) }}" class="btn btn-secondary"><x-icon name="alert" class="size-4" /> PO dari stok menipis</a>
                <a href="{{ route('erp.pembelian.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat PO</a></x-slot:actions>
        @endif
    </x-page-header>
    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="PO menunggu barang" :value="rp($ringkas['dipesan'])" icon="clock" color="sky" />
        <x-stat label="Pembelian bulan ini" :value="rp($ringkas['bulan_ini'])" icon="box" color="brand" />
        <x-stat label="Sisa hutang supplier" :value="rp($ringkas['hutang'])" icon="file" color="rose" :href="auth()->user()->hasRole('keuangan', 'manajer', 'purchasing') ? route('erp.hutang') : null" />
    </div>
    <div class="card">
        <form class="flex flex-wrap gap-3 border-b border-slate-100 p-4">
            <input name="q" value="{{ request('q') }}" class="input max-w-xs" placeholder="No. PO / supplier…">
            <select name="status" class="input w-auto" onchange="this.form.submit()"><option value="">Semua status</option>
                @foreach(\App\Models\Pembelian::STATUS as $k => [$l])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
        </form>
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>No. PO</th><th>Tanggal</th><th>Supplier</th><th class="text-right">Item</th><th class="text-right">Total</th><th>Status</th><th>Pembayaran</th><th></th></tr></thead>
            <tbody>
            @forelse($pembelians as $p)
                <tr>
                    <td class="font-mono text-sm font-semibold">{{ $p->no_po }}</td>
                    <td>{{ $p->tanggal->translatedFormat('d M Y') }}</td>
                    <td>{{ $p->supplier->nama }}</td>
                    <td class="text-right">{{ $p->items_count }}</td>
                    <td class="text-right">{{ rp($p->total) }}</td>
                    <td><x-badge :color="\App\Models\Pembelian::STATUS[$p->status][1]">{{ \App\Models\Pembelian::STATUS[$p->status][0] }}</x-badge></td>
                    <td>@if($p->status === 'diterima')
                            @if($p->lunas())<x-badge color="emerald">Lunas</x-badge>@else<span class="text-xs">Sisa {{ rp($p->sisa()) }}</span>
                                @if($p->jatuh_tempo?->lte(today()))<x-badge color="rose">Jatuh tempo</x-badge>@endif @endif
                        @else — @endif</td>
                    <td class="text-right"><a href="{{ route('erp.pembelian.show', $p) }}" class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /></a></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty icon="box" text="Belum ada pembelian." /></td></tr>
            @endforelse
            </tbody></table></div>
        @if($pembelians->hasPages())<div class="border-t border-slate-100 p-4">{{ $pembelians->links() }}</div>@endif
    </div>
</x-layouts.app>
