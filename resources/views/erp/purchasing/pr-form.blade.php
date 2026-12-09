<x-layouts.app title="Buat Permintaan Pembelian (PR)">
    @php
        $obatMap = $obats->mapWithKeys(fn ($o) => [$o->id => ['satuan' => $o->satuan, 'harga' => (float) $o->harga_beli, 'stok' => (int) $o->stok]]);
        $defaultRows = $saran->isNotEmpty()
            ? $saran->values()->all()
            : [['obat_id' => '', 'qty' => 1, 'estimasi_harga' => 0, 'catatan' => '']];
        $awal = old('items', $defaultRows);
    @endphp
    <x-page-header title="Buat Permintaan Pembelian (PR)" subtitle="Ajukan kebutuhan stok untuk direview dan diproses ke PO oleh purchasing.">
        <x-slot:actions><a href="{{ route('erp.pr.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    @if($jumlahSaran > 0 && $saran->isEmpty())
        <div class="mb-4 flex items-center justify-between rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <span>Terdapat <b>{{ $jumlahSaran }} SKU</b> dengan stok di bawah batas minimum.</span>
            <a href="{{ route('erp.pr.create', ['saran' => 1]) }}" class="btn btn-secondary btn-sm">Isi otomatis dari stok menipis</a>
        </div>
    @endif

    <form method="POST" action="{{ route('erp.pr.store') }}" class="card"
          x-data="{ obat: @js($obatMap), items: @js($awal),
                    pilih(it) { const o = this.obat[it.obat_id]; if (o && (!it.estimasi_harga || +it.estimasi_harga === 0)) { it.estimasi_harga = o.harga; } },
                    get total() { return this.items.reduce((s, i) => s + (+i.qty || 0) * (+i.estimasi_harga || 0), 0) } }">
        @csrf
        @if($errors->any())
            <div class="mx-5 mt-5 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $errors->first() }}</div>
        @endif
        <div class="card-body grid gap-4 sm:grid-cols-4">
            <x-field name="tanggal" label="Tanggal PR" type="date" :value="today()->format('Y-m-d')" required />
            <x-field name="dibutuhkan_tgl" label="Dibutuhkan tanggal" type="date" />
            <x-field name="prioritas" label="Prioritas" type="select" :options="['normal' => 'Normal', 'mendesak' => 'Mendesak']" value="normal" required />
            <x-field name="catatan" label="Catatan" placeholder="mis. Kebutuhan stok bulanan" />
        </div>

        <div class="overflow-x-auto px-5">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase text-slate-500">
                        <th class="py-2">Obat / BHP</th>
                        <th class="w-28 py-2">Qty</th>
                        <th class="w-36 py-2">Estimasi Harga</th>
                        <th class="w-44 py-2">Catatan item</th>
                        <th class="w-36 py-2 text-right">Subtotal</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <template x-for="(it, i) in items" :key="i">
                    <tr class="border-t border-slate-100">
                        <td class="py-2 pr-2">
                            <select :name="`items[${i}][obat_id]`" x-model="it.obat_id" @change="pilih(it)" class="input" required>
                                <option value="">— pilih obat —</option>
                                @foreach($obats as $o)
                                    <option value="{{ $o->id }}">{{ $o->kode }} · {{ $o->nama }} (stok {{ $o->stok }}/{{ $o->stok_minimal }})</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="py-2 pr-2">
                            <div class="flex items-center gap-1">
                                <input type="number" min="1" max="100000" :name="`items[${i}][qty]`" x-model.number="it.qty" class="input text-right" required>
                                <span class="text-xs text-slate-400" x-text="obat[it.obat_id]?.satuan ?? ''"></span>
                            </div>
                        </td>
                        <td class="py-2 pr-2">
                            <input type="number" min="0" step="0.01" :name="`items[${i}][estimasi_harga]`" x-model.number="it.estimasi_harga" class="input text-right">
                        </td>
                        <td class="py-2 pr-2">
                            <input type="text" maxlength="200" :name="`items[${i}][catatan]`" x-model="it.catatan" class="input" placeholder="Opsional">
                        </td>
                        <td class="py-2 text-right font-semibold" x-text="rupiah((+it.qty || 0) * (+it.estimasi_harga || 0))"></td>
                        <td class="py-2 pl-2">
                            <button type="button" @click="items.length > 1 && items.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button>
                        </td>
                    </tr>
                </template>
                </tbody>
            </table>
            <button type="button" @click="items.push({ obat_id: '', qty: 1, estimasi_harga: 0, catatan: '' })" class="btn btn-ghost btn-sm mt-2">
                <x-icon name="plus" class="size-4" /> Tambah item
            </button>
        </div>

        <div class="mt-4 flex items-center justify-between border-t border-slate-100 px-5 py-4">
            <div class="text-sm">Estimasi total: <b class="text-base text-slate-800" x-text="rupiah(total)"></b></div>
            <button class="btn btn-primary"><x-icon name="check" class="size-4" /> Ajukan Permintaan Beli</button>
        </div>
    </form>
</x-layouts.app>
