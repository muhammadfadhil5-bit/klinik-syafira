<x-layouts.print title="Invoice {{ $p->no_invoice }}" :kertas="$bentuk['kertas']">
    @php $rp = fn ($n) => number_format($n, 0, ',', '.'); $k = $p->kunjungan; @endphp
    @if(session('info'))
        <div class="mx-auto mt-6 max-w-2xl rounded-xl bg-amber-50 p-3 text-sm font-semibold text-amber-800 ring-1 ring-amber-200 print:hidden" role="status">{{ session('info') }}</div>
    @endif
    @if($bentuk['kertas'] === 'A5')<style>.kwitansi-a5 { zoom: .8; }</style>@endif
    <div @class(['mx-auto my-6 max-w-2xl bg-white p-10 shadow print:my-0 print:p-0 print:shadow-none', 'kwitansi-a5' => $bentuk['kertas'] === 'A5'])>
        <div class="flex items-start justify-between">
            <div class="flex items-center gap-3">
                @if($bentuk['logo'] && $klinik['logo'])<img src="{{ $klinik['logo'] }}" alt="Logo" class="h-12 w-auto max-w-44 shrink-0 object-contain">@endif
                <div>
                    <div class="flex items-center gap-2 text-lg font-extrabold text-brand-700">@unless($klinik['logo'] || ! $bentuk['logo'])<x-icon name="heart" class="size-5" />@endunless {{ $klinik['nama'] }}</div>
                    <div class="text-xs text-slate-500">{{ $klinik['alamat'] }}<br>{{ $klinik['telepon'] }}</div>
                    @if($bentuk['kop'] !== '')<div class="text-xs text-slate-500">{{ $bentuk['kop'] }}</div>@endif
                </div>
            </div>
            <div class="text-right">
                <div class="text-2xl font-black tracking-tight text-slate-800">{{ $bentuk['judul'] }}</div>
                <div class="font-mono text-sm text-slate-600">{{ $p->no_invoice }}</div>
                <div class="text-xs text-slate-500">{{ $p->created_at->translatedFormat('d F Y, H:i') }}</div>
            </div>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-4 rounded-xl bg-slate-50 p-4 text-sm print:ring-1 print:ring-slate-200">
            <div><div class="text-xs text-slate-500">Pasien</div><div class="font-bold">{{ $k->pasien->nama }}</div><div class="text-xs">RM {{ $k->pasien->no_rm }}</div></div>
            <div><div class="text-xs text-slate-500">Layanan</div><div class="font-bold">{{ $k->poli->nama }}</div><div class="text-xs">{{ $k->dokter->nama }} · {{ $k->penjamin->nama }}</div></div>
        </div>
        <table class="mt-6 w-full text-sm">
            <thead><tr class="border-b-2 border-slate-800 text-left"><th class="py-2">Uraian</th><th class="py-2 text-center">Qty</th><th class="py-2 text-right">Jumlah (Rp)</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @if($p->biaya_konsul > 0 || ! ($k->poli->fisio || $k->poli->mcu || $k->poli->ambulans))<tr><td class="py-1.5">Jasa konsultasi dokter</td><td class="text-center">1</td><td class="text-right">{{ $rp($p->biaya_konsul) }}</td></tr>@endif
                @foreach($k->tindakans as $t)<tr><td class="py-1.5">{{ $t->tindakan->nama }}</td><td class="text-center">{{ $t->qty }}</td><td class="text-right">{{ $rp($t->subtotal) }}</td></tr>@endforeach
                @foreach($k->orderPenunjangs()->ditagih()->with('items.tindakan')->get() as $o)@foreach($o->items as $pi)<tr><td class="py-1.5">{{ $o->jenis === 'lab' ? 'Lab' : 'Radiologi' }} · {{ $pi->tindakan->nama }}</td><td class="text-center">1</td><td class="text-right">{{ $rp($pi->tarif) }}</td></tr>@endforeach @endforeach
                @foreach($k->resep?->items ?? [] as $r)<tr><td class="py-1.5">{{ $r->obat->nama }}</td><td class="text-center">{{ $r->qty }}</td><td class="text-right">{{ $rp($r->subtotal) }}</td></tr>@endforeach
                @if($p->biaya_admin > 0)<tr><td class="py-1.5">Administrasi{{ ($k->poli->eksekutif || $k->poli->igd || $k->poli->vk || $k->poli->fisio || $k->poli->mcu) ? ' & layanan '.$k->poli->nama : '' }}</td><td class="text-center">1</td><td class="text-right">{{ $rp($p->biaya_admin) }}</td></tr>@endif
            </tbody>
        </table>
        <div class="ml-auto mt-4 w-72 space-y-1 border-t-2 border-slate-800 pt-3 text-sm">
            @if($p->diskon > 0)<div class="flex justify-between"><span>Diskon</span><span>- {{ $rp($p->diskon) }}</span></div>@endif
            <div class="flex justify-between font-bold"><span>Total</span><span>{{ $rp($p->total) }}</span></div>
            @if($p->ditanggung_penjamin > 0)<div class="flex justify-between text-emerald-700"><span>Ditanggung {{ $k->penjamin->nama }}</span><span>- {{ $rp($p->ditanggung_penjamin) }}</span></div>@endif
            <div class="flex justify-between rounded-lg bg-brand-50 px-2 py-1.5 text-base font-black text-brand-800"><span>Dibayar pasien</span><span>Rp {{ $rp($p->total - $p->ditanggung_penjamin) }}</span></div>
            <div class="flex justify-between text-slate-500"><span>{{ \App\Models\Pembayaran::METODE[$p->metode] ?? $p->metode }}</span><span>{{ $rp($p->bayar) }}</span></div>
            @if($p->kembali > 0)<div class="flex justify-between text-slate-500"><span>Kembali</span><span>{{ $rp($p->kembali) }}</span></div>@endif
        </div>
        <div class="mt-10 flex items-end justify-between text-xs text-slate-500">
            <div class="max-w-xs">{{ $bentuk['catatan'] }}</div>
            <div class="text-center"><div>{{ $bentuk['penanda'] }}</div><div class="mt-10 font-bold text-slate-700">{{ $p->kasir?->name }}</div></div>
        </div>
    </div>
    @if($k->rujukan || $k->mcu)
        <div class="no-print mb-4 flex flex-wrap justify-center gap-2">
            @include('kasir.surat', ['k' => $k, 'ringkas' => false])
        </div>
    @endif
    <div class="no-print mb-8 flex items-center justify-center gap-4">
        <a href="{{ route('kasir.index') }}" class="text-sm font-semibold text-brand-700 hover:underline">← Kembali ke daftar kasir</a>
        @if(auth()->user()->hasRole('kasir'))
            <span class="text-slate-300">·</span>
            <a href="{{ route('kasir.revisi', $p) }}" class="text-sm font-semibold text-slate-600 hover:text-brand-700 hover:underline">Revisi Pembayaran</a>
        @endif
    </div>
</x-layouts.print>
