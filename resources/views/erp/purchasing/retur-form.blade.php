<x-layouts.app title="Buat Retur Pembelian">
    <x-page-header title="Buat Retur Pembelian" subtitle="Pilih PO yang sudah diterima, lalu tentukan jumlah barang yang dikembalikan ke supplier.">
        <x-slot:actions><a href="{{ route('erp.retur.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('erp.retur.create') }}" class="card mb-6 p-5">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[280px] flex-1">
                <label class="label">Pilih PO yang sudah diterima</label>
                <select name="pembelian_id" class="input" onchange="this.form.submit()">
                    <option value="">— pilih dokumen PO —</option>
                    @foreach($pos as $p)
                        <option value="{{ $p->id }}" @selected($poTerpilih?->id === $p->id)>
                            {{ $p->no_po }} · {{ $p->supplier->nama }} ({{ $p->tanggal_terima?->translatedFormat('d M Y') }} · {{ rp($p->total) }})
                        </option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-secondary">Muat Item PO</button>
        </div>
    </form>

    @if($poTerpilih)
        @php
            $barisAwal = $poTerpilih->items->values()->map(function ($it, $idx) use ($sudahRetur) {
                $sdh = (int) ($sudahRetur[$it->obat_id] ?? 0);
                $sisaPo = max(0, (int) $it->qty - $sdh);
                $maks = min($sisaPo, max(0, (int) $it->obat->stok));
                return [
                    'obat_id' => $it->obat_id,
                    'harga' => (float) $it->harga,
                    'qty' => (int) old("items.{$idx}.qty", 0),
                    'maks' => $maks,
                ];
            })->all();
        @endphp
        <form method="POST" action="{{ route('erp.retur.store') }}" class="card"
              x-data="{ rows: @js($barisAwal), ppnPersen: {{ (float) $poTerpilih->ppn_persen }},
                        get subtotal() { return this.rows.reduce((s, r) => s + (+r.qty || 0) * r.harga, 0) },
                        get ppn() { return Math.round(this.subtotal * this.ppnPersen) / 100 },
                        get total() { return this.subtotal + this.ppn } }">
            @csrf
            <input type="hidden" name="pembelian_id" value="{{ $poTerpilih->id }}">
            <div class="card-head">
                <div>
                    <div class="card-title">PO {{ $poTerpilih->no_po }} · {{ $poTerpilih->supplier->nama }}</div>
                    <div class="text-xs text-slate-500">Faktur {{ $poTerpilih->no_faktur ?: '—' }} · PPN {{ (float) $poTerpilih->ppn_persen }}%</div>
                </div>
                <div class="text-right text-sm">
                    <span class="text-slate-500">Sisa hutang PO:</span> <b class="text-slate-800">{{ rp($poTerpilih->sisa()) }}</b>
                </div>
            </div>

            @if($errors->any())
                <div class="mx-5 mt-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $errors->first() }}</div>
            @endif

            <div class="card-body grid gap-4 sm:grid-cols-3">
                <x-field name="tanggal" label="Tanggal retur" type="date" :value="today()->format('Y-m-d')" required />
                <x-field name="alasan" label="Alasan retur" required class="sm:col-span-2" placeholder="mis. Kemasan rusak / mendekati kedaluwarsa / salah kirim" />
            </div>

            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Obat / BHP</th>
                            <th class="text-right">Qty Beli</th>
                            <th class="text-right">Sudah Retur</th>
                            <th class="text-right">Stok Kini</th>
                            <th class="text-right">Harga Beli</th>
                            <th class="w-36 text-right">Qty Retur</th>
                            <th class="w-36 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($poTerpilih->items->values() as $idx => $it)
                        @php
                            $sdh = (int) ($sudahRetur[$it->obat_id] ?? 0);
                            $maks = min(max(0, (int) $it->qty - $sdh), max(0, (int) $it->obat->stok));
                        @endphp
                        <tr>
                            <td>
                                <div class="font-semibold">{{ $it->obat->nama }}</div>
                                <div class="font-mono text-xs text-slate-400">{{ $it->obat->kode }}@if($it->batch) · Batch {{ $it->batch }}@endif</div>
                                <input type="hidden" name="items[{{ $idx }}][obat_id]" value="{{ $it->obat_id }}">
                            </td>
                            <td class="text-right">{{ $it->qty }} {{ $it->obat->satuan }}</td>
                            <td class="text-right text-slate-500">{{ $sdh }}</td>
                            <td class="text-right">{{ $it->obat->stok }}</td>
                            <td class="text-right">{{ rp($it->harga) }}</td>
                            <td class="text-right">
                                <input type="number" min="0" max="{{ $maks }}" name="items[{{ $idx }}][qty]"
                                       x-model.number="rows[{{ $idx }}].qty" class="input text-right" @readonly($maks === 0)>
                                <div class="mt-0.5 text-[11px] text-slate-400">Maks {{ $maks }}</div>
                            </td>
                            <td class="text-right font-semibold" x-text="rupiah((+rows[{{ $idx }}].qty || 0) * rows[{{ $idx }}].harga)"></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 px-5 py-4">
                <div class="space-y-0.5 text-sm">
                    <div>Subtotal retur: <b x-text="rupiah(subtotal)"></b>@if((float) $poTerpilih->ppn_persen > 0) · PPN {{ (float) $poTerpilih->ppn_persen }}%: <b x-text="rupiah(ppn)"></b>@endif</div>
                    <div>Total penyesuaian hutang & persediaan: <b class="text-base text-rose-700" x-text="rupiah(total)"></b></div>
                </div>
                <button class="btn btn-primary" onclick="return confirm('Simpan retur pembelian? Stok gudang dan hutang supplier akan langsung dikurangi.')">
                    <x-icon name="check" class="size-4" /> Simpan Retur Pembelian
                </button>
            </div>
        </form>
    @else
        <div class="card"><x-empty icon="file" text="Pilih dokumen PO yang sudah diterima terlebih dahulu." /></div>
    @endif
</x-layouts.app>
