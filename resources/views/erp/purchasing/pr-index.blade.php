<x-layouts.app title="Permintaan Pembelian (PR)">
    <x-page-header title="Permintaan Pembelian (PR)" subtitle="Pengajuan kebutuhan obat & BHP dari gudang atau farmasi ke tim purchasing.">
        @if(auth()->user()->hasRole('inventory', 'purchasing', 'apoteker'))
            <x-slot:actions>
                <a href="{{ route('erp.pr.create', ['saran' => 1]) }}" class="btn btn-secondary"><x-icon name="alert" class="size-4" /> PR dari stok menipis</a>
                <a href="{{ route('erp.pr.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat PR</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Menunggu persetujuan" :value="$ringkas['diajukan']" icon="clock" color="amber" sub="Perlu review purchasing / manajer" />
        <x-stat label="Disetujui / siap PO" :value="$ringkas['disetujui']" icon="check" color="sky" sub="Siap dikonversi menjadi PO" />
        <x-stat label="Sudah jadi PO" :value="$ringkas['dipesan']" icon="file" color="emerald" />
    </div>

    <form class="mb-4 flex flex-wrap gap-2">
        <input name="q" value="{{ request('q') }}" placeholder="Cari no. PR..." class="input max-w-xs">
        <select name="status" class="input w-52">
            <option value="">Semua status</option>
            @foreach(\App\Models\PermintaanBeli::STATUS as $k => $v)
                <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v[0] }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary">Filter</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>No. PR</th>
                    <th>Tanggal</th>
                    <th>Prioritas</th>
                    <th class="text-right">Item</th>
                    <th class="text-right">Estimasi Total</th>
                    <th>Pemohon</th>
                    <th>Status / PO</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse($prs as $pr)
                <tr>
                    <td class="font-mono text-sm font-semibold">{{ $pr->no_pr }}</td>
                    <td>
                        {{ $pr->tanggal->translatedFormat('d M Y') }}
                        @if($pr->dibutuhkan_tgl)
                            <div class="text-xs text-slate-400">Butuh {{ $pr->dibutuhkan_tgl->translatedFormat('d M Y') }}</div>
                        @endif
                    </td>
                    <td>
                        <x-badge :color="\App\Models\PermintaanBeli::PRIORITAS[$pr->prioritas][1] ?? 'slate'">
                            {{ \App\Models\PermintaanBeli::PRIORITAS[$pr->prioritas][0] ?? $pr->prioritas }}
                        </x-badge>
                    </td>
                    <td class="text-right">{{ $pr->items->count() }} SKU</td>
                    <td class="text-right font-semibold">{{ rp($pr->estimasiTotal()) }}</td>
                    <td>{{ $pr->user?->name ?? '—' }}</td>
                    <td>
                        <x-badge :color="\App\Models\PermintaanBeli::STATUS[$pr->status][1]">
                            {{ \App\Models\PermintaanBeli::STATUS[$pr->status][0] }}
                        </x-badge>
                        @if($pr->pembelian)
                            <div class="mt-0.5 text-xs">
                                <a href="{{ route('erp.pembelian.show', $pr->pembelian) }}" class="font-mono text-brand-700 hover:underline">{{ $pr->pembelian->no_po }}</a>
                            </div>
                        @endif
                    </td>
                    <td class="text-right">
                        <a href="{{ route('erp.pr.show', $pr) }}" class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /></a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty icon="clipboard" text="Belum ada permintaan pembelian (PR)." /></td></tr>
            @endforelse
            </tbody>
        </table>
        @if($prs->hasPages())<div class="border-t border-slate-100 p-4">{{ $prs->links() }}</div>@endif
    </div>
</x-layouts.app>
