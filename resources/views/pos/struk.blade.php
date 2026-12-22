<x-layouts.print :title="'Struk '.$p->no_nota" :autoprint="session()->has('success')">
    <div class="no-print mx-auto mt-4 flex w-[72mm] justify-center">
        <a href="{{ route('pos.index') }}" class="btn btn-primary btn-sm"><x-icon name="plus" class="size-4" /> Transaksi Baru</a>
    </div>
    <div class="mx-auto my-6 w-[72mm] bg-white p-4 font-mono text-[11px] text-slate-900 shadow print:my-0 print:shadow-none">
        <div class="text-center">
            <x-logo-outlet :outlet="$outlet" class="mx-auto mb-1 size-10 grayscale" />
            <div class="font-sans text-sm font-extrabold">{{ $outlet->nama }}</div>
            @if($outlet->alamat)<div class="text-[10px]">{{ $outlet->alamat }}</div>@endif
            @if($outlet->telepon)<div class="text-[10px]">Telp. {{ $outlet->telepon }}</div>@endif
        </div>
        <div class="my-2 border-t border-dashed border-slate-400"></div>
        <div class="flex justify-between"><span>No</span><b>{{ $p->no_nota }}</b></div>
        <div class="flex justify-between"><span>Tanggal</span><span>{{ $p->tanggal->format('d/m/Y H:i') }}</span></div>
        <div class="flex justify-between"><span>Kasir</span><span>{{ $p->kasir?->name ?? '—' }}</span></div>
        @if($p->pembeli_nama)<div class="flex justify-between gap-2"><span>Pembeli</span><span class="truncate">{{ $p->pembeli_nama }}</span></div>@endif
        <div class="my-2 border-t border-dashed border-slate-400"></div>
        @foreach($p->items as $it)
            <div>{{ $it->nama_obat }}</div>
            <div class="flex justify-between pl-2"><span>{{ $it->qty }} {{ $it->satuan }} × {{ number_format((float) $it->harga, 0, ',', '.') }}</span><span>{{ number_format((float) $it->subtotal, 0, ',', '.') }}</span></div>
        @endforeach
        <div class="my-2 border-t border-dashed border-slate-400"></div>
        <div class="flex justify-between"><span>Subtotal</span><span>{{ number_format((float) $p->subtotal, 0, ',', '.') }}</span></div>
        @if((float) $p->diskon > 0)<div class="flex justify-between"><span>Diskon</span><span>-{{ number_format((float) $p->diskon, 0, ',', '.') }}</span></div>@endif
        <div class="flex justify-between text-sm font-bold"><span>TOTAL</span><span>{{ number_format((float) $p->total, 0, ',', '.') }}</span></div>
        <div class="flex justify-between"><span>{{ \App\Models\PenjualanBebas::METODE[$p->metode] ?? $p->metode }}</span><span>{{ number_format((float) $p->dibayar, 0, ',', '.') }}</span></div>
        @if((float) $p->kembalian > 0)<div class="flex justify-between"><span>Kembali</span><span>{{ number_format((float) $p->kembalian, 0, ',', '.') }}</span></div>@endif
        @if($p->status === 'batal')
            <div class="my-2 border-2 border-rose-600 py-1 text-center font-sans text-sm font-black text-rose-600">DIBATALKAN</div>
        @endif
        <div class="my-2 border-t border-dashed border-slate-400"></div>
        <div class="text-center text-[10px]">Terima kasih. Semoga lekas sembuh.<br>Barang yang sudah dibeli tidak dapat ditukar.</div>
    </div>
</x-layouts.print>
