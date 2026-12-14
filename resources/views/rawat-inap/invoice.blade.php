<x-layouts.print :title="'Kwitansi '.$ri->no_invoice">
    <div class="mx-auto my-6 max-w-2xl bg-white p-10 shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between">
            <div class="flex items-center gap-3"><x-logo-outlet class="size-12" /><div><div class="text-lg font-extrabold text-brand-700">{{ $klinik['nama'] }}</div><div class="text-xs text-slate-500">{{ $klinik['alamat'] }}<br>{{ $klinik['telepon'] }}</div></div></div>
            <div class="text-right"><div class="text-2xl font-black">KWITANSI RAWAT INAP</div><div class="font-mono text-sm">{{ $ri->no_invoice }}</div><div class="text-xs text-slate-500">{{ $ri->lunas_at->translatedFormat('d F Y H:i') }}</div></div>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-4 rounded-xl bg-slate-50 p-4 text-sm print:ring-1 print:ring-slate-200">
            <div><div class="text-xs text-slate-500">Pasien</div><div class="font-bold">{{ $ri->pasien->nama }}</div><div class="text-xs">RM {{ $ri->pasien->no_rm }} · {{ $ri->no_ranap }}</div></div>
            <div><div class="text-xs text-slate-500">Perawatan</div><div class="font-bold">{{ $ri->masuk_at->translatedFormat('d M') }} – {{ $ri->keluar_at->translatedFormat('d M Y') }} ({{ $ri->lamaRawat() }} hari)</div><div class="text-xs">{{ $ri->dokter->nama }} · {{ $ri->penjamin->nama }}</div></div>
        </div>
        <table class="mt-6 w-full text-sm">
            <thead><tr class="border-b-2 border-slate-800 text-left"><th class="py-2">Uraian</th><th class="py-2 text-right">Qty</th><th class="py-2 text-right">Jumlah</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($rincian['kamar'] as $k)<tr><td class="py-1.5">{{ $k['uraian'] }}</td><td class="text-right">{{ $k['hari'] }} hr</td><td class="text-right">{{ rp($k['subtotal']) }}</td></tr>@endforeach
                @foreach($rincian['items'] as $t)<tr><td class="py-1.5">{{ $t->uraian }}</td><td class="text-right">{{ rtrim(rtrim(number_format($t->qty, 2, ',', '.'), '0'), ',') }}</td><td class="text-right">{{ rp($t->subtotal) }}</td></tr>@endforeach
            </tbody>
        </table>
        <div class="ml-auto mt-4 w-80 space-y-1 border-t-2 border-slate-800 pt-3 text-sm">
            <div class="flex justify-between font-bold"><span>Total</span><span>{{ rp($ri->total) }}</span></div>
            @if((float) $ri->diskon)<div class="flex justify-between"><span>Diskon</span><span>-{{ rp($ri->diskon) }}</span></div>@endif
            @if((float) $ri->ditanggung_penjamin)<div class="flex justify-between"><span>Ditanggung {{ $ri->penjamin->nama }}</span><span>-{{ rp($ri->ditanggung_penjamin) }}</span></div>@endif
            @if((float) $ri->deposit_dipakai)<div class="flex justify-between"><span>Deposit</span><span>-{{ rp($ri->deposit_dipakai) }}</span></div>@endif
            <div class="flex justify-between text-base font-extrabold"><span>{{ $ri->dibayar >= 0 ? 'Dibayar' : 'Kelebihan deposit dikembalikan' }}</span><span>{{ rp(abs($ri->dibayar)) }}</span></div>
            <div class="text-xs text-slate-500">Metode: {{ \App\Models\Pembayaran::METODE[$ri->metode] ?? $ri->metode }} · Kasir: {{ $ri->kasir?->name }}</div>
        </div>
    </div>
</x-layouts.print>
