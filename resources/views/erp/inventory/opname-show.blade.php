<x-layouts.app :title="'Opname '.$opname->no_opname">
    <x-page-header :title="'Stok Opname '.$opname->no_opname" :subtitle="$opname->tanggal->translatedFormat('d F Y').' · Petugas: '.($opname->user?->name ?? '—')">
        <x-slot:actions><a href="{{ route('erp.inventory.opname.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Total SKU diperiksa" :value="$opname->total_item" icon="box" />
        <x-stat label="Item berselisih" :value="$opname->item_selisih" icon="alert" color="amber" />
        <x-stat label="Total nilai selisih" :value="((float) $opname->nilai_selisih > 0 ? '+' : '').rp($opname->nilai_selisih)" icon="wallet" :color="(float) $opname->nilai_selisih < 0 ? 'rose' : 'emerald'" />
    </div>

    <div class="card overflow-x-auto">
        @if($opname->catatan)<div class="border-b border-slate-100 px-5 py-3 text-sm text-slate-600"><b>Catatan:</b> {{ $opname->catatan }}</div>@endif
        <table class="table">
            <thead><tr><th>SKU / Obat</th><th class="text-right">Stok Sistem</th><th class="text-right">Stok Fisik</th><th class="text-right">Selisih</th><th class="text-right">Nilai Selisih</th><th>Keterangan</th></tr></thead>
            <tbody>
            @foreach($opname->items as $it)
                <tr @class(['bg-amber-50/40' => $it->selisih !== 0])>
                    <td><div class="font-semibold text-slate-800">{{ $it->obat?->nama }}</div><div class="font-mono text-xs text-slate-400">{{ $it->obat?->kode }}</div></td>
                    <td class="text-right">{{ $it->stok_sistem }}</td>
                    <td class="text-right font-semibold">{{ $it->stok_fisik }}</td>
                    <td @class(['text-right font-bold', 'text-rose-600' => $it->selisih < 0, 'text-emerald-700' => $it->selisih > 0, 'text-slate-400' => $it->selisih === 0])>{{ $it->selisih > 0 ? '+'.$it->selisih : $it->selisih }}</td>
                    <td class="text-right">{{ rp($it->nilai_selisih) }}</td>
                    <td class="text-xs text-slate-500">{{ $it->keterangan ?: '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-layouts.app>
