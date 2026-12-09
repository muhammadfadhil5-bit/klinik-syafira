<x-layouts.app :title="'Piutang '.$penjamin->nama">
    <x-page-header :title="'Piutang '.$penjamin->nama" subtitle="Rincian tagihan per kunjungan untuk pengajuan klaim.">
        <x-slot:actions><a href="{{ route('erp.piutang.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>
    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
        <div>
            <x-erp.filter :dari="$dari" :sampai="$sampai" :konsolidasi="false" />
            <div class="card overflow-x-auto"><table class="table">
                <thead><tr><th>Tanggal</th><th>Invoice</th><th>Pasien</th><th class="text-right">Total</th><th class="text-right">Ditanggung</th></tr></thead>
                <tbody>
                @forelse($tagihan as $t)
                    <tr><td>{{ $t->created_at->translatedFormat('d M Y') }}</td><td class="font-mono text-xs">{{ $t->no_invoice }}</td>
                        <td>{{ $t->kunjungan->pasien->nama }}<div class="text-xs text-slate-400">{{ $t->kunjungan->pasien->no_rm }} · {{ $t->kunjungan->pasien->no_kartu }}</div></td>
                        <td class="text-right">{{ rp($t->total) }}</td><td class="text-right font-semibold">{{ rp($t->ditanggung_penjamin) }}</td></tr>
                @empty
                    <tr><td colspan="5"><x-empty text="Tidak ada tagihan pada periode ini." /></td></tr>
                @endforelse
                </tbody></table>
                @if($tagihan->hasPages())<div class="border-t border-slate-100 p-4">{{ $tagihan->links() }}</div>@endif
            </div>
            @if($ranap->isNotEmpty())
                <div class="card mt-6 overflow-x-auto"><div class="card-head"><div class="card-title">Rawat inap</div></div><table class="table">
                    <thead><tr><th>Pulang</th><th>Invoice</th><th>Pasien</th><th class="text-right">Total</th><th class="text-right">Ditanggung</th></tr></thead>
                    <tbody>
                    @foreach($ranap as $r)
                        <tr><td>{{ $r->lunas_at->translatedFormat('d M Y') }}</td><td class="font-mono text-xs">{{ $r->no_invoice }}<div class="text-slate-400">{{ $r->no_ranap }}</div></td>
                            <td>{{ $r->pasien->nama }}<div class="text-xs text-slate-400">{{ $r->pasien->no_rm }} · {{ $r->pasien->no_kartu }}</div></td>
                            <td class="text-right">{{ rp($r->total) }}</td><td class="text-right font-semibold">{{ rp($r->ditanggung_penjamin) }}</td></tr>
                    @endforeach
                    </tbody></table></div>
            @endif
        </div>
        <div class="space-y-6">
            <div class="card"><div class="card-body space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">Total tagihan</span><span>{{ rp($saldo?->tagihan ?? 0) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Diterima</span><span>{{ rp($saldo?->diterima ?? 0) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Selisih klaim</span><span>{{ rp($saldo?->selisih ?? 0) }}</span></div>
                <div class="flex justify-between border-t border-slate-100 pt-2 text-base font-extrabold"><span>Saldo piutang</span><span>{{ rp($saldo?->saldo ?? 0) }}</span></div>
            </div></div>
            @if(auth()->user()->hasRole('keuangan') && ($saldo?->saldo ?? 0) > 0)
                <form method="POST" action="{{ route('erp.piutang.lunasi', $penjamin) }}" class="card">@csrf
                    <div class="card-head"><div class="card-title">Catat pelunasan klaim</div></div>
                    <div class="card-body grid gap-3">
                        <div class="grid grid-cols-2 gap-3"><x-field name="tanggal" label="Tanggal" type="date" :value="today()->format('Y-m-d')" required />
                            <x-field name="akun" label="Ke" type="select" :options="['bank' => 'Bank', 'kas' => 'Kas']" /></div>
                        <x-field name="jumlah" label="Jumlah diterima" type="number" step="0.01" :value="$saldo->saldo" required />
                        <x-field name="selisih" label="Selisih / klaim ditolak" type="number" step="0.01" value="0" hint="Bagian yang tidak dibayar penjamin — dibebankan." />
                        <x-field name="no_bukti" label="No. bukti / BAST" />
                        <button class="btn btn-primary justify-center">Simpan Pelunasan</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-layouts.app>
