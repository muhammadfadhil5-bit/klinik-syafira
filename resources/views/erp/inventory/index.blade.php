<x-layouts.app title="Inventory & Gudang">
    <x-page-header title="Inventory & Gudang" subtitle="Pemantauan stok obat & BHP, valuasi persediaan, batch penerimaan, serta akses cepat opname dan transfer antar-outlet.">
        <x-slot:actions>
            @if(auth()->user()->hasRole('inventory', 'apoteker'))
                <a href="{{ route('erp.inventory.opname.create') }}" class="btn btn-secondary"><x-icon name="clipboard" class="size-4" /> Stok Opname</a>
                <a href="{{ route('erp.inventory.transfer.create') }}" class="btn btn-secondary"><x-icon name="refresh" class="size-4" /> Transfer Outlet</a>
                <a href="{{ route('obat.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah SKU</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="Total SKU aktif" :value="number_format($ringkas['sku'], 0, ',', '.')" icon="box" color="brand" />
        <x-stat label="Nilai persediaan" :value="rp($ringkas['nilai'])" icon="wallet" color="emerald" />
        <x-stat label="Stok menipis / habis" :value="$ringkas['menipis'].' ('.$ringkas['habis'].' habis)'" icon="alert" color="rose" :href="route('erp.inventory.index', ['filter' => 'menipis'])" />
        <x-stat label="Kedaluwarsa ≤ 90 hr" :value="$ringkas['expired']" icon="clock" color="amber" :href="route('erp.inventory.index', ['filter' => 'expired'])" />
        <x-stat label="Transfer berjalan" :value="$ringkas['transfer_aktif']" icon="refresh" color="sky" :href="route('erp.inventory.transfer.index')" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
                <input name="q" value="{{ request('q') }}" class="input max-w-xs" placeholder="Cari kode / nama obat…">
                <select name="kategori" class="input w-auto" onchange="this.form.submit()">
                    <option value="">Semua kategori</option>
                    @foreach($kategoris as $k)<option value="{{ $k }}" @selected(request('kategori') === $k)>{{ $k }}</option>@endforeach
                </select>
                <select name="filter" class="input w-auto" onchange="this.form.submit()">
                    <option value="">Semua status stok</option>
                    <option value="habis" @selected(request('filter') === 'habis')>Stok habis (0)</option>
                    <option value="menipis" @selected(request('filter') === 'menipis')>Stok menipis</option>
                    <option value="expired" @selected(request('filter') === 'expired')>Mendekati ED ≤ 90 hr</option>
                </select>
                <button class="btn btn-secondary btn-sm">Filter</button>
            </form>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>SKU / Nama</th><th class="text-right">Stok</th><th class="text-right">Min</th><th>Batch / ED</th><th class="text-right">Nilai HPP</th><th></th></tr></thead>
                    <tbody>
                    @forelse($obats as $o)
                        @php $b = $batchTerbaru[$o->id] ?? null; @endphp
                        <tr>
                            <td>
                                <div class="font-semibold text-slate-800">{{ $o->nama }}</div>
                                <div class="font-mono text-xs text-slate-400">{{ $o->kode }} @if($o->kategori) · {{ $o->kategori }} @endif</div>
                            </td>
                            <td class="text-right">
                                <span @class(['font-bold', 'text-rose-600' => $o->stok <= $o->stok_minimal, 'text-slate-800' => $o->stok > $o->stok_minimal])>{{ number_format($o->stok, 0, ',', '.') }}</span>
                                <span class="text-xs text-slate-400">{{ $o->satuan }}</span>
                            </td>
                            <td class="text-right text-xs text-slate-500">{{ $o->stok_minimal }}</td>
                            <td class="text-xs">
                                @if($b)<div class="font-mono text-slate-600">{{ $b->batch }}</div>@endif
                                @if($o->expired_at)
                                    <span @class(['text-rose-600 font-semibold' => $o->expired_at->lte(today()->addMonths(3)), 'text-slate-500' => $o->expired_at->gt(today()->addMonths(3))])>ED {{ $o->expired_at->translatedFormat('d M Y') }}</span>
                                @else <span class="text-slate-400">—</span> @endif
                            </td>
                            <td class="text-right font-semibold">{{ rp($o->stok * $o->harga_beli) }}</td>
                            <td class="text-right">
                                @if(auth()->user()->hasRole('inventory', 'apoteker'))
                                    <a href="{{ route('obat.kartu-stok', $o) }}" class="btn btn-ghost btn-sm" title="Kartu stok"><x-icon name="file" class="size-4" /></a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="box" text="Tidak ada item inventory." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($obats->hasPages())<div class="border-t border-slate-100 p-4">{{ $obats->links() }}</div>@endif
        </div>

        <div class="card h-fit">
            <div class="card-head"><div class="card-title">Mutasi stok terakhir</div></div>
            <ul class="divide-y divide-slate-100 text-sm">
                @forelse($mutasiTerakhir as $m)
                    <li class="px-5 py-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate font-semibold text-slate-800">{{ $m->obat?->nama }}</span>
                            <x-badge :color="$m->qty >= 0 ? 'emerald' : 'rose'">{{ $m->qty >= 0 ? '+'.$m->qty : $m->qty }}</x-badge>
                        </div>
                        <div class="mt-0.5 text-xs text-slate-500">{{ $m->keterangan }} @if($m->referensi) · <span class="font-mono">{{ $m->referensi }}</span>@endif</div>
                        <div class="mt-0.5 text-[11px] text-slate-400">{{ $m->created_at->translatedFormat('d M H:i') }} · sisa {{ $m->stok_akhir }}</div>
                    </li>
                @empty
                    <li><x-empty icon="file" text="Belum ada mutasi stok." /></li>
                @endforelse
            </ul>
        </div>
    </div>
</x-layouts.app>
