<x-layouts.app :title="'PO '.$po->no_po">
    <x-page-header :title="'PO '.$po->no_po" :subtitle="$po->supplier->nama.' · '.$po->tanggal->translatedFormat('d F Y')">
        <x-slot:actions>
            @if($po->status === 'diterima' && auth()->user()->hasRole('inventory', 'purchasing', 'apoteker'))
                <a href="{{ route('erp.retur.create', ['pembelian_id' => $po->id]) }}" class="btn btn-secondary"><x-icon name="refresh" class="size-4" /> Retur</a>
            @endif
            <a href="{{ route('erp.pembelian.cetak', $po) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak PO</a>
            <a href="{{ route('erp.pembelian.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a>
        </x-slot:actions>
    </x-page-header>
    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
        <form method="POST" action="{{ route('erp.pembelian.terima', $po) }}" class="card">
            @csrf
            <div class="card-head"><div class="card-title">Item pesanan</div><x-badge :color="\App\Models\Pembelian::STATUS[$po->status][1]">{{ \App\Models\Pembelian::STATUS[$po->status][0] }}</x-badge></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Obat</th><th class="text-right">Qty</th><th class="text-right">Harga</th><th class="text-right">Subtotal</th><th>Batch</th><th>Kedaluwarsa</th></tr></thead>
                <tbody>
                @foreach($po->items as $it)
                    <tr><td>{{ $it->obat->nama }}<div class="font-mono text-xs text-slate-400">{{ $it->obat->kode }}</div></td>
                        <td class="text-right">{{ $it->qty }} {{ $it->obat->satuan }}</td><td class="text-right">{{ rp($it->harga) }}</td><td class="text-right">{{ rp($it->subtotal) }}</td>
                        @if($po->status === 'dipesan' && auth()->user()->hasRole('inventory', 'purchasing', 'apoteker'))
                            <td><input name="items[{{ $it->id }}][batch]" value="{{ old('items.'.$it->id.'.batch') }}" class="input w-28" placeholder="No. batch">@error('items.'.$it->id.'.batch')<p class="error">{{ $message }}</p>@enderror</td>
                            <td><input type="date" name="items[{{ $it->id }}][expired_at]" value="{{ old('items.'.$it->id.'.expired_at') }}" class="input w-40">@error('items.'.$it->id.'.expired_at')<p class="error">{{ $message }}</p>@enderror</td>
                        @else
                            <td class="font-mono text-xs">{{ $it->batch ?? '—' }}</td><td>{{ $it->expired_at?->translatedFormat('d M Y') ?? '—' }}</td>
                        @endif</tr>
                @endforeach
                </tbody>
                <tfoot class="text-sm">
                    <tr><td colspan="3" class="px-4 py-1 text-right">Subtotal</td><td class="px-4 py-1 text-right">{{ rp($po->subtotal) }}</td><td colspan="2"></td></tr>
                    @if((float) $po->diskon)<tr><td colspan="3" class="px-4 py-1 text-right">Diskon</td><td class="px-4 py-1 text-right">-{{ rp($po->diskon) }}</td><td colspan="2"></td></tr>@endif
                    @if((float) $po->ppn)<tr><td colspan="3" class="px-4 py-1 text-right">PPN {{ (float) $po->ppn_persen }}%</td><td class="px-4 py-1 text-right">{{ rp($po->ppn) }}</td><td colspan="2"></td></tr>@endif
                    <tr class="font-extrabold"><td colspan="3" class="px-4 py-2 text-right">Total</td><td class="px-4 py-2 text-right">{{ rp($po->total) }}</td><td colspan="2"></td></tr>
                </tfoot>
            </table></div>
            @if($po->status === 'dipesan' && auth()->user()->hasRole('inventory', 'purchasing', 'apoteker'))
                @if($errors->any())<div class="mx-5 mb-3 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $errors->first() }}</div>@endif
                <div class="grid gap-4 border-t border-slate-100 p-5 sm:grid-cols-3">
                    <x-field name="no_faktur" label="No. faktur supplier" required />
                    <x-field name="tanggal_terima" label="Tanggal terima" type="date" :value="today()->format('Y-m-d')" required />
                    <div class="flex items-end"><button class="btn btn-primary w-full justify-center" onclick="return confirm('Terima barang? Stok akan bertambah dan hutang supplier tercatat.')"><x-icon name="check" class="size-4" /> Terima Barang</button></div>
                </div>
            @endif
        </form>
        @if($po->status === 'dipesan' && auth()->user()->hasRole('purchasing', 'apoteker'))
            <form method="POST" action="{{ route('erp.pembelian.batal', $po) }}" class="xl:col-start-1" onsubmit="return confirm('Batalkan PO ini?')">@csrf<button class="btn btn-ghost btn-sm text-rose-600"><x-icon name="x" class="size-4" /> Batalkan PO</button></form>
        @endif

        <div class="space-y-6 xl:col-start-2 xl:row-span-2 xl:row-start-1">
            <div class="card"><div class="card-body space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">Dibuat oleh</span><span>{{ $po->user?->name }}</span></div>
                @if($po->status === 'diterima')
                    <div class="flex justify-between"><span class="text-slate-500">Faktur</span><span class="font-mono">{{ $po->no_faktur }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Diterima</span><span>{{ $po->tanggal_terima->translatedFormat('d M Y') }} · {{ $po->penerima?->name }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Jatuh tempo</span><span @class(['font-semibold text-rose-600' => ! $po->lunas() && $po->jatuh_tempo->lte(today())])>{{ $po->jatuh_tempo->translatedFormat('d M Y') }}</span></div>
                    <div class="flex justify-between border-t border-slate-100 pt-2"><span class="text-slate-500">Dibayar</span><span>{{ rp($po->dibayar) }}</span></div>
                    @if((float) $po->retur_total > 0)
                        <div class="flex justify-between text-amber-700"><span>Retur pembelian</span><span>-{{ rp($po->retur_total) }}</span></div>
                    @endif
                    <div class="flex justify-between text-base font-extrabold"><span>Sisa hutang</span><span>{{ rp($po->sisa()) }}</span></div>
                @endif
                @if($po->catatan)<div class="border-t border-slate-100 pt-2 text-slate-600">{{ $po->catatan }}</div>@endif
            </div></div>

            @if($po->status === 'diterima')
                <div class="card">
                    <div class="card-head"><div class="card-title">Pembayaran hutang</div></div>
                    <ul class="divide-y divide-slate-100 text-sm">
                        @forelse($po->pembayarans as $b)<li class="flex justify-between px-5 py-2"><span>{{ $b->tanggal->translatedFormat('d M Y') }} · {{ strtoupper($b->akun) }}</span><span class="font-semibold">{{ rp($b->jumlah) }}</span></li>
                        @empty<li class="px-5 py-3 text-slate-400">Belum ada pembayaran.</li>@endforelse
                    </ul>
                    @if(! $po->lunas() && auth()->user()->hasRole('keuangan'))
                        <form method="POST" action="{{ route('erp.pembelian.bayar', $po) }}" class="grid gap-3 border-t border-slate-100 p-5">@csrf
                            <div class="grid grid-cols-2 gap-3"><x-field name="tanggal" label="Tanggal" type="date" :value="today()->format('Y-m-d')" required />
                                <x-field name="akun" label="Dari" type="select" :options="['bank' => 'Bank', 'kas' => 'Kas']" /></div>
                            <x-field name="jumlah" label="Jumlah" type="number" step="0.01" :value="$po->sisa()" required />
                            <button class="btn btn-primary justify-center">Bayar Hutang</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
