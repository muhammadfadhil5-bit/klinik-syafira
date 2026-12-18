<x-layouts.app title="Transfer Antar-Outlet">
    <x-page-header title="Transfer Stok Antar-Outlet" subtitle="Distribusi stok obat & BHP antar cabang klinik lengkap dengan jurnal transit antar-outlet.">
        @if($jumlahOutlet > 1 && auth()->user()->hasRole('inventory', 'apoteker'))
            <x-slot:actions><a href="{{ route('erp.inventory.transfer.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat Transfer</a></x-slot:actions>
        @endif
    </x-page-header>

    <div class="card">
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <select name="status" class="input w-auto" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach(\App\Models\TransferStok::STATUS as $k => [$l])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
            </select>
            @if(auth()->user()->bisaKonsolidasi())
                <select name="outlet" class="input w-auto" onchange="this.form.submit()">
                    <option value="">Outlet {{ $outletAktif->kode }} saja</option>
                    <option value="semua" @selected(\App\Http\Controllers\Erp\ErpController::konsolidasi(request()))>Semua outlet (konsolidasi)</option>
                </select>
            @endif
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>No. Transfer</th><th>Tanggal</th><th>Asal → Tujuan</th><th class="text-right">Item</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($transfers as $t)
                    <tr>
                        <td class="font-mono text-sm font-semibold">{{ $t->no_transfer }}</td>
                        <td>{{ $t->tanggal->translatedFormat('d M Y') }}</td>
                        <td>
                            <span class="font-mono font-bold text-brand-700">{{ $t->outletAsal->kode }}</span> {{ $t->outletAsal->nama }}
                            <span class="mx-1 text-slate-400">→</span>
                            <span class="font-mono font-bold text-sky-700">{{ $t->outletTujuan->kode }}</span> {{ $t->outletTujuan->nama }}
                        </td>
                        <td class="text-right">{{ $t->items_count }}</td>
                        <td><x-badge :color="\App\Models\TransferStok::STATUS[$t->status][1]">{{ \App\Models\TransferStok::STATUS[$t->status][0] }}</x-badge></td>
                        <td class="text-right"><a href="{{ route('erp.inventory.transfer.show', $t) }}" class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /></a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="refresh" text="Belum ada transfer stok antar-outlet." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($transfers->hasPages())<div class="border-t border-slate-100 p-4">{{ $transfers->links() }}</div>@endif
    </div>
</x-layouts.app>
