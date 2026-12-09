<x-layouts.app title="Stok Opname">
    <x-page-header title="Stok Opname" subtitle="Riwayat pemeriksaan stok fisik vs sistem beserta penyesuaian persediaan otomatis ke akuntansi.">
        @if(auth()->user()->hasRole('inventory', 'apoteker'))
            <x-slot:actions><a href="{{ route('erp.inventory.opname.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat Stok Opname</a></x-slot:actions>
        @endif
    </x-page-header>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>No. Opname</th><th>Tanggal</th><th class="text-right">Diperiksa</th><th class="text-right">Berselisih</th><th class="text-right">Nilai Selisih</th><th>Petugas</th><th></th></tr></thead>
            <tbody>
            @forelse($opnames as $o)
                <tr>
                    <td class="font-mono text-sm font-semibold">{{ $o->no_opname }}</td>
                    <td>{{ $o->tanggal->translatedFormat('d M Y') }}</td>
                    <td class="text-right">{{ $o->total_item }} SKU</td>
                    <td class="text-right"><x-badge :color="$o->item_selisih > 0 ? 'amber' : 'emerald'">{{ $o->item_selisih }} item</x-badge></td>
                    <td @class(['text-right font-semibold', 'text-rose-600' => (float) $o->nilai_selisih < 0, 'text-emerald-700' => (float) $o->nilai_selisih > 0])>{{ ((float) $o->nilai_selisih > 0 ? '+' : '').rp($o->nilai_selisih) }}</td>
                    <td>{{ $o->user?->name ?? '—' }}</td>
                    <td class="text-right"><a href="{{ route('erp.inventory.opname.show', $o) }}" class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /></a></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty icon="clipboard" text="Belum ada dokumen stok opname." /></td></tr>
            @endforelse
            </tbody>
        </table>
        @if($opnames->hasPages())<div class="border-t border-slate-100 p-4">{{ $opnames->links() }}</div>@endif
    </div>
</x-layouts.app>
