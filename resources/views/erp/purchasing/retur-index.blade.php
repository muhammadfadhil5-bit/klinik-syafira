<x-layouts.app title="Retur Pembelian">
    <x-page-header title="Retur Pembelian ke Supplier" subtitle="Pengembalian barang rusak/ED/salah kirim ke supplier beserta penyesuaian stok dan hutang otomatis.">
        @if(auth()->user()->hasRole('inventory', 'purchasing', 'apoteker'))
            <x-slot:actions><a href="{{ route('erp.retur.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat Retur</a></x-slot:actions>
        @endif
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Total dokumen retur" :value="$ringkas['jumlah']" icon="refresh" color="brand" />
        <x-stat label="Retur bulan ini" :value="rp($ringkas['total_bulan'])" icon="wallet" color="amber" />
        <x-stat label="Akumulasi nilai retur" :value="rp($ringkas['total_semua'])" icon="chart" color="rose" />
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>No. Retur</th>
                    <th>Tanggal</th>
                    <th>No. PO</th>
                    <th>Supplier</th>
                    <th class="text-right">Item</th>
                    <th class="text-right">Total Retur</th>
                    <th>Alasan</th>
                    <th>Petugas</th>
                </tr>
            </thead>
            <tbody>
            @forelse($returs as $r)
                <tr>
                    <td class="font-mono text-sm font-semibold">{{ $r->no_retur }}</td>
                    <td>{{ $r->tanggal->translatedFormat('d M Y') }}</td>
                    <td class="font-mono text-sm">
                        @if($r->pembelian)
                            <a href="{{ route('erp.pembelian.show', $r->pembelian) }}" class="text-brand-700 hover:underline">{{ $r->pembelian->no_po }}</a>
                        @else
                            —
                        @endif
                    </td>
                    <td class="font-semibold">{{ $r->supplier?->nama ?? '—' }}</td>
                    <td class="text-right">{{ $r->items_count }} SKU</td>
                    <td class="text-right font-semibold text-rose-700">{{ rp($r->total) }}</td>
                    <td class="max-w-xs text-slate-600">{{ $r->alasan }}</td>
                    <td>{{ $r->user?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty icon="refresh" text="Belum ada dokumen retur pembelian." /></td></tr>
            @endforelse
            </tbody>
        </table>
        @if($returs->hasPages())<div class="border-t border-slate-100 p-4">{{ $returs->links() }}</div>@endif
    </div>
</x-layouts.app>
