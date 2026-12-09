<x-layouts.app title="Laporan Kunjungan">
    <x-page-header title="Laporan Kunjungan" :subtitle="$dari->translatedFormat('d M Y').' – '.$sampai->translatedFormat('d M Y')" />
    <x-laporan-filter :dari="$dari" :sampai="$sampai" jenis="kunjungan">
        <div><label class="label">Poli</label><select name="poli_id" class="input"><option value="">Semua</option>@foreach($polis as $p)<option value="{{ $p->id }}" @selected(request('poli_id')==$p->id)>{{ $p->nama }}</option>@endforeach</select></div>
        <div><label class="label">Status</label><select name="status" class="input"><option value="">Semua</option>@foreach(\App\Models\Kunjungan::STATUS as $k => [$l])<option value="{{ $k }}" @selected(request('status')==$k)>{{ $l }}</option>@endforeach</select></div>
    </x-laporan-filter>

    <div class="mb-6 grid gap-4 md:grid-cols-3">
        <x-stat label="Total kunjungan" :value="number_format($ringkas['total'])" icon="clipboard" :sub="'Baru '.$ringkas['baru'].' · Lama '.$ringkas['lama']" />
        <div class="card p-5"><div class="mb-2 text-[13px] font-medium text-slate-500">Per poli</div>@foreach($ringkas['per_poli'] as $r)<div class="flex justify-between text-sm"><span>{{ $r->nama }}</span><b>{{ $r->total }}</b></div>@endforeach</div>
        <div class="card p-5"><div class="mb-2 text-[13px] font-medium text-slate-500">Per penjamin</div>@foreach($ringkas['per_penjamin'] as $r)<div class="flex justify-between text-sm"><span>{{ $r->nama }}</span><b>{{ $r->total }}</b></div>@endforeach</div>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Tanggal</th><th>No. Reg</th><th>Pasien</th><th>Poli</th><th>Dokter</th><th>Penjamin</th><th>Jenis</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($rows as $k)
                <tr>
                    <td class="whitespace-nowrap">{{ $k->tanggal->format('d/m/Y') }}</td>
                    <td class="font-mono text-xs">{{ $k->no_registrasi }}</td>
                    <td><div class="font-semibold">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }}</div></td>
                    <td>{{ $k->poli->nama }}</td><td>{{ $k->dokter->nama }}</td><td>{{ $k->penjamin->nama }}</td>
                    <td>{{ ucfirst($k->jenis) }}</td><td><x-status :k="$k" /></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty text="Tidak ada data pada periode ini." /></td></tr>
            @endforelse
            </tbody>
        </table>
        @if($rows->hasPages())<div class="border-t border-slate-100 p-4 no-print">{{ $rows->links() }}</div>@endif
    </div>
</x-layouts.app>
