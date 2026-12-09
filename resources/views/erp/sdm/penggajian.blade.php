<x-layouts.app title="Penggajian">
    <x-page-header title="Penggajian" subtitle="Gaji tetap + jasa medis − potongan BPJS (4%) − PPh 21 (estimasi tarif efektif)." />
    <form method="POST" action="{{ route('erp.sdm.penggajian.hitung') }}" class="card mb-6 flex flex-wrap items-end gap-3 p-4">@csrf
        <x-field name="periode" label="Periode" type="month" :value="today()->subMonthNoOverflow()->format('Y-m')" required />
        <button class="btn btn-primary"><x-icon name="refresh" class="size-4" /> Hitung Gaji</button>
        <p class="text-xs text-slate-500">Dihitung dari pegawai aktif outlet ini; jasa medis dari data dokter yang terhubung.</p>
    </form>
    <div class="card overflow-x-auto"><table class="table">
        <thead><tr><th>Periode</th><th class="text-right">Pegawai</th><th class="text-right">Bruto</th><th class="text-right">Potongan</th><th class="text-right">Netto</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse($penggajians as $g)
            <tr><td class="font-semibold">{{ $g->periodeLabel() }}</td><td class="text-right">{{ $g->items_count }}</td><td class="text-right">{{ rp($g->total_bruto) }}</td>
                <td class="text-right">{{ rp($g->total_potongan) }}</td><td class="text-right font-bold">{{ rp($g->total_netto) }}</td>
                <td>@if($g->status === 'dibayar')<x-badge color="emerald">Dibayar {{ $g->tanggal_bayar->translatedFormat('d M') }}</x-badge>@else<x-badge color="amber">Draft</x-badge>@endif</td>
                <td class="text-right"><a href="{{ route('erp.sdm.penggajian.show', $g) }}" class="btn btn-secondary btn-sm">Buka</a></td></tr>
        @empty
            <tr><td colspan="7"><x-empty icon="wallet" text="Belum ada penggajian." /></td></tr>
        @endforelse
        </tbody></table></div>
</x-layouts.app>
