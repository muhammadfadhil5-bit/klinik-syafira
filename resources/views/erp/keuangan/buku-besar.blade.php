<x-layouts.app title="Buku Besar">
    <x-page-header title="Buku Besar" :subtitle="$bb['akun']->kode.' · '.$bb['akun']->nama.' — saldo normal '.($bb['akun']->saldo_normal === 'D' ? 'debit' : 'kredit')" />
    <x-erp.filter :dari="$dari" :sampai="$sampai" :label="$label">
        <div><label class="label">Akun</label><select name="akun_id" class="input w-auto">
            @foreach($akuns as $a)<option value="{{ $a->id }}" @selected($a->id === $bb['akun']->id)>{{ $a->kode }} · {{ $a->nama }}</option>@endforeach</select></div>
    </x-erp.filter>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Tanggal</th><th>No. Jurnal</th><th>Keterangan</th><th class="text-right">Debit</th><th class="text-right">Kredit</th><th class="text-right">Saldo</th></tr></thead>
            <tbody>
                <tr class="bg-slate-50 font-semibold"><td colspan="5">Saldo awal</td><td class="text-right">{{ rp($bb['awal']) }}</td></tr>
                @forelse($bb['rows'] as $r)
                    <tr><td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($r->tanggal)->translatedFormat('d M Y') }}</td>
                        <td class="font-mono text-xs">{{ $r->no_jurnal }}</td>
                        <td>{{ $r->keterangan }}@if($r->ket)<span class="text-xs text-slate-400"> · {{ $r->ket }}</span>@endif</td>
                        <td class="text-right">{{ (float) $r->debit ? rp($r->debit) : '' }}</td><td class="text-right">{{ (float) $r->kredit ? rp($r->kredit) : '' }}</td>
                        <td class="text-right font-semibold">{{ rp($r->saldo) }}</td></tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="book" text="Tidak ada mutasi pada periode ini." /></td></tr>
                @endforelse
                <tr class="border-t-2 border-slate-200 font-bold"><td colspan="3">Saldo akhir</td><td class="text-right">{{ rp($bb['rows']->sum('debit')) }}</td><td class="text-right">{{ rp($bb['rows']->sum('kredit')) }}</td><td class="text-right">{{ rp($bb['akhir']) }}</td></tr>
            </tbody>
        </table>
    </div>
</x-layouts.app>
