<x-layouts.app title="Rujukan">
    <x-page-header title="Rujukan Lanjut" subtitle="Daftar pasien yang dirujuk ke rumah sakit." />
    <div class="card">
        <form class="flex flex-wrap items-end gap-3 border-b border-slate-100 p-4">
            <div><label class="label">Dari</label><input type="date" name="dari" value="{{ $dari->format('Y-m-d') }}" class="input"></div>
            <div><label class="label">Sampai</label><input type="date" name="sampai" value="{{ $sampai->format('Y-m-d') }}" class="input"></div>
            <div><label class="label">Status</label><select name="status" class="input"><option value="">Semua</option>@foreach(\App\Models\Rujukan::STATUS as $k => [$l])<option value="{{ $k }}" @selected(request('status')==$k)>{{ $l }}</option>@endforeach</select></div>
            <div class="min-w-48 flex-1"><label class="label">Pasien</label><input name="q" value="{{ request('q') }}" class="input" placeholder="Nama / No. RM / No. kartu"></div>
            <button class="btn btn-primary">Tampilkan</button>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Pasien</th><th>Diagnosa</th><th>Tujuan</th><th>Rencana rujuk</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($rujukans as $r)
                    @php $k = $r->kunjungan; [$sl, $sc] = $r->statusLabel(); @endphp
                    <tr>
                        <td class="whitespace-nowrap">{{ $k->tanggal->format('d/m/Y') }}<div class="text-xs text-slate-400">{{ $k->poli->nama }}</div></td>
                        <td><div class="font-semibold">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }}</div></td>
                        <td class="text-xs">@foreach($k->diagnosas as $d)<div><b class="font-mono">{{ $d->icd10->kode }}</b> {{ $d->icd10->nama }}</div>@endforeach</td>
                        <td><div class="font-semibold">{{ $r->tujuanLabel() }}</div><div class="text-xs text-slate-500">{{ $r->nm_ppk }}</div></td>
                        <td class="text-sm">{{ $r->tgl_est_rujuk?->format('d/m/Y') }}@if($r->kd_tacc > 0)<div class="text-[11px] text-amber-700">TACC: {{ $r->alasan_tacc }}</div>@endif</td>
                        <td><x-badge :color="$sc">{{ $sl }}</x-badge>@if($r->no_rujukan)<div class="mt-1 font-mono text-[11px] text-slate-500">{{ $r->no_rujukan }}</div>@endif
                            @if($r->error)<div class="mt-1 max-w-xs text-xs text-rose-600">{{ $r->error }}</div>@endif</td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <a href="{{ route('rujukan.cetak', $r) }}" target="_blank" class="btn btn-ghost btn-sm" title="Cetak surat"><x-icon name="printer" class="size-4" /></a>
                                @if(in_array($r->status, ['draft', 'gagal']) && $k->bpjs_status !== null && in_array($k->status, ['kasir', 'farmasi', 'selesai']) && auth()->user()->hasRole('pendaftaran', 'perawat', 'dokter', 'kasir'))
                                    <form method="POST" action="{{ route('bpjs.sinkron', $k) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="refresh" class="size-4" /> Kirim</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="building" text="Belum ada rujukan pada periode ini." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($rujukans->hasPages())<div class="border-t border-slate-100 p-4">{{ $rujukans->links() }}</div>@endif
    </div>
</x-layouts.app>
