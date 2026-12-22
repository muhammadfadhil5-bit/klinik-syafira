<x-layouts.app title="Buat Pesanan ke Apotek">
    @php
        $obatMap = $obats->keyBy('id');
        $awal = old('items', [['obat_id' => '', 'qty' => 1]]);
    @endphp
    <x-page-header title="Pesan Obat ke Apotek" :subtitle="'Outlet '.$outletAktif->kode.' · '.$outletAktif->nama.' memesan ke '.$apotek->nama">
        <x-slot:actions><a href="{{ route('erp.pesanan.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    @if($apoteks->count() > 1)
        <form class="mb-4 flex items-center gap-2">
            <label class="label mb-0" for="apotek">Apotek pemasok</label>
            <select id="apotek" name="apotek" class="input w-auto" onchange="this.form.submit()">
                @foreach($apoteks as $a)<option value="{{ $a->id }}" @selected($a->id === $apotek->id)>{{ $a->kode }} · {{ $a->nama }}</option>@endforeach
            </select>
        </form>
    @endif

    <form method="POST" action="{{ route('erp.pesanan.store') }}" class="card"
          x-data="{ obat: @js($obatMap), items: @js($awal),
                    get total() { return this.items.reduce((s, i) => s + (+i.qty || 0) * (this.obat[i.obat_id]?.harga ?? 0), 0) } }">
        @csrf
        <input type="hidden" name="outlet_pemasok_id" value="{{ $apotek->id }}">
        <div class="card-body">
            <x-field name="catatan" label="Catatan untuk pusat / apotek" placeholder="mis. Stok paracetamol menipis untuk minggu depan" />
            @error('outlet_pemasok_id')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="overflow-x-auto px-5">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-slate-500"><th class="py-2">Obat di apotek</th><th class="w-28 py-2 text-right">Stok saya</th><th class="w-36 py-2">Qty pesan</th><th class="w-36 py-2 text-right">Estimasi</th><th></th></tr></thead>
                <tbody>
                <template x-for="(it, i) in items" :key="i">
                    <tr class="border-t border-slate-100">
                        <td class="py-2 pr-2">
                            <select :name="`items[${i}][obat_id]`" x-model="it.obat_id" class="input" required>
                                <option value="">— pilih obat —</option>
                                @foreach($obats as $o)<option value="{{ $o['id'] }}">{{ $o['label'] }} (stok apotek {{ $o['stok'] }} {{ $o['satuan'] }})</option>@endforeach
                            </select>
                        </td>
                        <td class="py-2 pr-2 text-right text-slate-500" x-text="it.obat_id ? (obat[it.obat_id]?.stok_saya ?? 0) + ' ' + (obat[it.obat_id]?.satuan ?? '') : '—'"></td>
                        <td class="py-2 pr-2">
                            <div class="flex items-center gap-1">
                                <input type="number" min="1" :name="`items[${i}][qty]`" x-model.number="it.qty" class="input text-right" required>
                                <span class="text-xs text-slate-400" x-text="obat[it.obat_id]?.satuan ?? ''"></span>
                            </div>
                        </td>
                        <td class="py-2 text-right font-semibold" x-text="rupiah((+it.qty || 0) * (obat[it.obat_id]?.harga ?? 0))"></td>
                        <td class="py-2 pl-2"><button type="button" @click="items.length > 1 && items.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button></td>
                    </tr>
                </template>
                </tbody>
            </table>
            <button type="button" @click="items.push({ obat_id: '', qty: 1 })" class="btn btn-ghost btn-sm mt-2"><x-icon name="plus" class="size-4" /> Tambah obat</button>
            @error('items')<p class="error">{{ $message }}</p>@enderror
            @error('items.*')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
            <div class="text-sm">Estimasi nilai: <b class="text-base text-slate-800" x-text="rupiah(total)"></b>
                <span class="block text-xs text-slate-500">HPP apotek + markup {{ rtrim(rtrim(number_format($apotek->markupApotek(), 2, ',', '.'), '0'), ',') }}%. Harga final mengikuti HPP saat dikirim dan markup yang disetujui pusat.</span></div>
            <button class="btn btn-primary"><x-icon name="check" class="size-4" /> Ajukan ke Pusat</button>
        </div>
    </form>
</x-layouts.app>
