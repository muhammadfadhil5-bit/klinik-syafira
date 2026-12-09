<x-layouts.app title="Buat Transfer Stok">
    @php
        $obatMap = $obats->mapWithKeys(fn ($o) => [$o->id => ['satuan' => $o->satuan, 'stok' => (int) $o->stok, 'harga' => (float) $o->harga_beli]]);
        $awal = old('items', [['obat_id' => '', 'qty' => 1]]);
    @endphp
    <x-page-header title="Kirim Transfer Stok" :subtitle="'Dari Outlet '.$outletAktif->kode.' · '.$outletAktif->nama.' ke outlet tujuan'">
        <x-slot:actions><a href="{{ route('erp.inventory.transfer.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    @if($tujuans->isEmpty())
        <div class="card"><x-empty icon="building" text="Belum ada outlet aktif lain yang dapat dijadikan tujuan transfer." /></div>
    @else
        <form method="POST" action="{{ route('erp.inventory.transfer.store') }}" class="card"
              x-data="{ obat: @js($obatMap), items: @js($awal),
                        get total() { return this.items.reduce((s, i) => s + (+i.qty || 0) * (this.obat[i.obat_id]?.harga ?? 0), 0) } }">
            @csrf
            <div class="card-body grid gap-4 sm:grid-cols-3">
                <x-field name="outlet_tujuan_id" label="Outlet tujuan" type="select" :options="['' => '— pilih outlet —'] + $tujuans->mapWithKeys(fn ($o) => [$o->id => $o->kode.' · '.$o->nama])->all()" required />
                <x-field name="tanggal" label="Tanggal kirim" type="date" :value="today()->format('Y-m-d')" required />
                <x-field name="catatan" label="Catatan" placeholder="mis. Permintaan stok cabang timur" />
            </div>
            <div class="overflow-x-auto px-5">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase text-slate-500"><th class="py-2">Obat / BHP</th><th class="w-36 py-2">Qty kirim</th><th class="w-36 py-2 text-right">Nilai HPP</th><th></th></tr></thead>
                    <tbody>
                    <template x-for="(it, i) in items" :key="i">
                        <tr class="border-t border-slate-100">
                            <td class="py-2 pr-2">
                                <select :name="`items[${i}][obat_id]`" x-model="it.obat_id" class="input" required>
                                    <option value="">— pilih obat —</option>
                                    @foreach($obats as $o)<option value="{{ $o->id }}">{{ $o->kode }} · {{ $o->nama }} (stok {{ $o->stok }} {{ $o->satuan }})</option>@endforeach
                                </select>
                            </td>
                            <td class="py-2 pr-2">
                                <div class="flex items-center gap-1">
                                    <input type="number" min="1" :max="obat[it.obat_id]?.stok ?? 100000" :name="`items[${i}][qty]`" x-model.number="it.qty" class="input text-right" required>
                                    <span class="text-xs text-slate-400" x-text="obat[it.obat_id]?.satuan ?? ''"></span>
                                </div>
                            </td>
                            <td class="py-2 text-right font-semibold" x-text="rupiah((+it.qty || 0) * (obat[it.obat_id]?.harga ?? 0))"></td>
                            <td class="py-2 pl-2"><button type="button" @click="items.length > 1 && items.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button></td>
                        </tr>
                    </template>
                    </tbody>
                </table>
                <button type="button" @click="items.push({ obat_id: '', qty: 1 })" class="btn btn-ghost btn-sm mt-2"><x-icon name="plus" class="size-4" /> Tambah item</button>
            </div>
            <div class="mt-4 flex items-center justify-between border-t border-slate-100 px-5 py-4">
                <div class="text-sm">Total nilai transfer: <b class="text-base text-slate-800" x-text="rupiah(total)"></b></div>
                <button class="btn btn-primary"><x-icon name="check" class="size-4" /> Kirim Transfer</button>
            </div>
        </form>
    @endif
</x-layouts.app>
