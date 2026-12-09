<x-layouts.app title="Laporan Penyakit">
    <x-page-header title="Laporan Penyakit (ICD-10)" :subtitle="$dari->translatedFormat('d M Y').' – '.$sampai->translatedFormat('d M Y')" />
    <x-laporan-filter :dari="$dari" :sampai="$sampai" jenis="penyakit" />
    @php $max = $rows->max('total') ?: 1; @endphp
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th class="w-12">#</th><th>Kode</th><th>Nama Penyakit</th><th class="text-center">L</th><th class="text-center">P</th><th class="w-1/4">Total</th></tr></thead>
            <tbody>
            @forelse($rows as $i => $r)
                <tr @class(['bg-brand-50/30' => $i < 10])>
                    <td class="font-bold text-slate-400">{{ $i + 1 }}</td>
                    <td class="font-mono font-bold text-brand-700">{{ $r->kode }}</td>
                    <td>{{ $r->nama }}</td>
                    <td class="text-center">{{ $r->l }}</td><td class="text-center">{{ $r->p }}</td>
                    <td><div class="flex items-center gap-3"><div class="h-2 flex-1 rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand-500" style="width: {{ $r->total / $max * 100 }}%"></div></div><b class="w-8 text-right">{{ $r->total }}</b></div></td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty icon="activity" text="Belum ada diagnosa pada periode ini." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
