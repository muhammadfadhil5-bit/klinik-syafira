<x-layouts.print :title="'PO '.$po->no_po">
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between">
            <div class="flex items-center gap-3"><x-logo-outlet class="size-12" /><div><div class="text-lg font-extrabold text-brand-700">{{ $klinik['nama'] }}</div><div class="text-xs text-slate-500">{{ $klinik['alamat'] }}<br>{{ $klinik['telepon'] }}</div></div></div>
            <div class="text-right"><div class="text-2xl font-black">PURCHASE ORDER</div><div class="font-mono text-sm">{{ $po->no_po }}</div><div class="text-xs text-slate-500">{{ $po->tanggal->translatedFormat('d F Y') }}</div></div>
        </div>
        <div class="mt-6 rounded-xl bg-slate-50 p-4 text-sm print:ring-1 print:ring-slate-200"><div class="text-xs text-slate-500">Kepada</div>
            <div class="font-bold">{{ $po->supplier->nama }}</div><div class="text-xs">{{ $po->supplier->alamat }} {{ $po->supplier->telepon }}</div></div>
        <table class="mt-6 w-full text-sm">
            <thead><tr class="border-b-2 border-slate-800 text-left"><th class="py-2">No</th><th class="py-2">Barang</th><th class="py-2 text-right">Qty</th><th class="py-2 text-right">Harga</th><th class="py-2 text-right">Jumlah</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($po->items as $i => $it)<tr><td class="py-1.5">{{ $i + 1 }}</td><td>{{ $it->obat->nama }}</td><td class="text-right">{{ $it->qty }} {{ $it->obat->satuan }}</td><td class="text-right">{{ rp($it->harga) }}</td><td class="text-right">{{ rp($it->subtotal) }}</td></tr>@endforeach
            </tbody>
        </table>
        <div class="ml-auto mt-4 w-72 space-y-1 border-t-2 border-slate-800 pt-3 text-sm">
            <div class="flex justify-between"><span>Subtotal</span><span>{{ rp($po->subtotal) }}</span></div>
            @if((float) $po->diskon)<div class="flex justify-between"><span>Diskon</span><span>-{{ rp($po->diskon) }}</span></div>@endif
            @if((float) $po->ppn)<div class="flex justify-between"><span>PPN {{ (float) $po->ppn_persen }}%</span><span>{{ rp($po->ppn) }}</span></div>@endif
            <div class="flex justify-between text-base font-extrabold"><span>Total</span><span>{{ rp($po->total) }}</span></div>
        </div>
        @if($po->catatan)<p class="mt-6 text-sm"><b>Catatan:</b> {{ $po->catatan }}</p>@endif
        <div class="mt-16 grid grid-cols-2 text-center text-sm"><div>Dipesan oleh,<div class="mt-16 font-semibold">{{ $po->user?->name }}</div></div><div>Disetujui,<div class="mt-16">(............................)</div></div></div>
    </div>
</x-layouts.print>
