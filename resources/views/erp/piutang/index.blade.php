<x-layouts.app title="Piutang Penjamin">
    <x-page-header title="Piutang Penjamin" subtitle="Tagihan yang ditanggung BPJS / asuransi / perusahaan, beserta umur piutang." />
    <x-erp.filter :label="$label" />
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat label="Saldo piutang" :value="rp($penjamins->sum('saldo'))" icon="shield" color="brand" />
        <x-stat label="Umur 0–30 hari" :value="rp($penjamins->sum('umur0'))" icon="clock" color="emerald" />
        <x-stat label="Umur 31–60 hari" :value="rp($penjamins->sum('umur30'))" icon="clock" color="amber" />
        <x-stat label="Umur > 60 hari" :value="rp($penjamins->sum('umur60'))" icon="alert" color="rose" />
    </div>
    <div class="card overflow-x-auto"><table class="table">
        <thead><tr><th>Penjamin</th><th class="text-right">Tagihan</th><th class="text-right">Diterima</th><th class="text-right">Selisih klaim</th><th class="text-right">Saldo</th><th class="text-right">0–30</th><th class="text-right">31–60</th><th class="text-right">&gt;60</th><th></th></tr></thead>
        <tbody>
        @forelse($penjamins as $p)
            <tr><td class="font-semibold">{{ $p->nama }}<div class="text-xs font-normal text-slate-400">{{ \App\Models\Penjamin::JENIS[$p->jenis] ?? $p->jenis }} · {{ $p->jml }} kunjungan</div></td>
                <td class="text-right">{{ rp($p->tagihan) }}</td><td class="text-right">{{ rp($p->diterima) }}</td><td class="text-right">{{ rp($p->selisih) }}</td>
                <td class="text-right font-bold">{{ rp($p->saldo) }}</td>
                <td class="text-right">{{ rp($p->umur0) }}</td><td class="text-right text-amber-700">{{ rp($p->umur30) }}</td><td class="text-right text-rose-600">{{ rp($p->umur60) }}</td>
                <td class="text-right">@if(! \App\Http\Controllers\Erp\ErpController::konsolidasi(request()))<a href="{{ route('erp.piutang.show', $p) }}" class="btn btn-secondary btn-sm">Rincian</a>@endif</td></tr>
        @empty
            <tr><td colspan="9"><x-empty icon="shield" text="Tidak ada piutang penjamin." /></td></tr>
        @endforelse
        </tbody></table></div>

    <div class="card mt-6"><div class="card-head"><div class="card-title">Pelunasan terakhir</div></div>
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Tanggal</th><th>Outlet</th><th>Penjamin</th><th>No. bukti</th><th class="text-right">Diterima</th><th class="text-right">Selisih</th></tr></thead>
            <tbody>
            @forelse($pelunasans as $l)
                <tr><td>{{ $l->tanggal->translatedFormat('d M Y') }}</td><td class="font-mono">{{ $l->outlet->kode }}</td><td>{{ $l->penjamin->nama }}</td><td class="font-mono text-xs">{{ $l->no_bukti ?? '—' }}</td>
                    <td class="text-right">{{ rp($l->jumlah) }}</td><td class="text-right">{{ rp($l->selisih) }}</td></tr>
            @empty
                <tr><td colspan="6" class="text-center text-slate-400">Belum ada pelunasan.</td></tr>
            @endforelse
            </tbody></table></div></div>
</x-layouts.app>
