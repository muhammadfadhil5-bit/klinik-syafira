<x-layouts.app title="Buat PO" :hideErrors="true">
    <x-page-header title="Buat Pesanan Pembelian" subtitle="Harga beli awal diambil dari harga pokok saat ini; ubah sesuai penawaran supplier.">
        <x-slot:actions><a href="{{ route('erp.pembelian.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>
    @if(! empty($pr))
        <div class="mb-4 flex items-center justify-between gap-3 rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-900 ring-1 ring-sky-200">
            <span>Konversi dari Permintaan Beli <b class="font-mono">{{ $pr->no_pr }}</b> ({{ $pr->items->count() }} item).</span>
            <a href="{{ route('erp.pr.show', $pr) }}" class="text-xs font-semibold underline">Lihat PR</a>
        </div>
    @elseif(! $saran->count() && $jumlahSaran)
        <div class="mb-4 flex items-center justify-between gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
            <span>{{ $jumlahSaran }} obat berada di bawah stok minimum.</span><a href="{{ route('erp.pembelian.create', ['saran' => 1]) }}" class="btn btn-secondary btn-sm">Isi otomatis</a></div>
    @endif
    @php
        $obatMap = $obats->mapWithKeys(fn ($o) => [$o->id => ['nama' => $o->nama, 'satuan' => $o->satuan, 'harga' => (float) $o->harga_beli, 'stok' => $o->stok]]);
        $awal = old('items', $saran->map(fn ($s) => ['obat_id' => $s['obat_id'], 'qty' => $s['qty'], 'harga' => $s['harga']])->values()->all() ?: [['obat_id' => '', 'qty' => 1, 'harga' => 0]]);
    @endphp
    <form method="POST" action="{{ route('erp.pembelian.store') }}" class="card"
          x-data="{ obat: @js($obatMap), items: @js($awal), diskon: {{ (float) old('diskon', 0) }}, ppn: {{ (float) old('ppn_persen', 11) }},
                    get sub() { return this.items.reduce((s, i) => s + (+i.qty || 0) * (+i.harga || 0), 0) },
                    get dpp() { return Math.max(0, this.sub - (+this.diskon || 0)) }, get pajak() { return Math.round(this.dpp * this.ppn) / 100 } }">
        @csrf
        @if(! empty($pr))<input type="hidden" name="permintaan_beli_id" value="{{ $pr->id }}">@endif
        <div class="card-body grid gap-4 sm:grid-cols-3">
            <x-field name="supplier_id" label="Supplier" type="select" :options="['' => '— pilih —'] + $suppliers->pluck('nama', 'id')->all()" required />
            <x-field name="tanggal" label="Tanggal PO" type="date" :value="today()->format('Y-m-d')" required />
            <div><label class="label">PPN</label><select name="ppn_persen" x-model.number="ppn" class="input"><option value="0">Tanpa PPN</option><option value="11">PPN 11%</option><option value="12">PPN 12%</option></select></div>
        </div>
        @if($errors->any())<div class="mx-5 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <div class="overflow-x-auto px-5">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-slate-500"><th class="py-2">Obat / BHP</th><th class="w-28 py-2">Qty</th><th class="w-40 py-2">Harga satuan</th><th class="w-36 py-2 text-right">Subtotal</th><th></th></tr></thead>
                <tbody>
                <template x-for="(it, i) in items" :key="i">
                    <tr class="border-t border-slate-100">
                        <td class="py-2 pr-2"><select :name="`items[${i}][obat_id]`" x-model="it.obat_id" @change="it.harga = obat[it.obat_id]?.harga ?? 0" class="input" required>
                            <option value="">— pilih obat —</option>
                            @foreach($obats as $o)<option value="{{ $o->id }}">{{ $o->kode }} · {{ $o->nama }} (stok {{ $o->stok }})</option>@endforeach</select></td>
                        <td class="py-2 pr-2"><div class="flex items-center gap-1"><input type="number" min="1" :name="`items[${i}][qty]`" x-model.number="it.qty" class="input text-right" required>
                            <span class="text-xs text-slate-400" x-text="obat[it.obat_id]?.satuan ?? ''"></span></div></td>
                        <td class="py-2 pr-2"><input type="number" min="0" step="0.01" :name="`items[${i}][harga]`" x-model.number="it.harga" class="input text-right" required></td>
                        <td class="py-2 text-right font-semibold" x-text="rupiah((+it.qty || 0) * (+it.harga || 0))"></td>
                        <td class="py-2 pl-2"><button type="button" @click="items.length > 1 && items.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button></td>
                    </tr>
                </template>
                </tbody>
            </table>
            <button type="button" @click="items.push({ obat_id: '', qty: 1, harga: 0 })" class="btn btn-ghost btn-sm mt-2"><x-icon name="plus" class="size-4" /> Tambah item</button>
        </div>
        <div class="grid gap-6 p-5 sm:grid-cols-2">
            <x-field name="catatan" label="Catatan untuk supplier" type="textarea" />
            <div class="space-y-2 rounded-xl bg-slate-50 p-4 text-sm">
                <div class="flex justify-between"><span>Subtotal</span><span x-text="rupiah(sub)"></span></div>
                <div class="flex items-center justify-between gap-3"><span>Diskon</span><input type="number" min="0" name="diskon" x-model.number="diskon" class="input w-40 text-right"></div>
                <div class="flex justify-between"><span x-text="'PPN ' + ppn + '%'"></span><span x-text="rupiah(pajak)"></span></div>
                <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-extrabold"><span>Total</span><span x-text="rupiah(dpp + pajak)"></span></div>
            </div>
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary">Simpan PO</button></div>
    </form>
</x-layouts.app>
