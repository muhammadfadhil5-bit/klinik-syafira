@php $k = $order->kunjungan; $p = $k->pasien; $judul = 'Hasil Pemeriksaan '.$order->jenisLabel(); @endphp
<x-layouts.print :title="$judul.' '.$order->no_order">
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <x-logo-outlet class="size-12" />
                <div>
                    <div class="text-lg font-extrabold">{{ $klinik['nama'] }}</div>
                    <div class="text-xs text-slate-600">{{ $klinik['alamat'] }} @if($klinik['telepon'])· Telp. {{ $klinik['telepon'] }}@endif</div>
                </div>
            </div>
            <div class="text-right text-xs"><div class="font-mono font-bold">{{ $order->no_order }}</div>@if($order->cito)<div class="font-bold text-rose-700">CITO</div>@endif</div>
        </div>

        <h1 class="mt-5 text-center text-base font-extrabold uppercase tracking-wider">{{ $judul }}</h1>

        <div class="mt-4 grid grid-cols-2 gap-x-8 gap-y-1 text-xs">
            <div class="flex"><span class="w-28 text-slate-500">Nama</span><b>{{ $p->nama }}</b></div>
            <div class="flex"><span class="w-28 text-slate-500">Dokter pengirim</span>{{ $order->dokter?->nama }}</div>
            <div class="flex"><span class="w-28 text-slate-500">No. RM</span>{{ $p->no_rm }}</div>
            <div class="flex"><span class="w-28 text-slate-500">Poli</span>{{ $k->poli->nama }}</div>
            <div class="flex"><span class="w-28 text-slate-500">JK / Umur</span>{{ $p->jenis_kelamin }} / {{ $p->umur }}</div>
            <div class="flex"><span class="w-28 text-slate-500">Diminta</span>{{ $order->created_at->format('d/m/Y H:i') }}</div>
            <div class="flex"><span class="w-28 text-slate-500">Penjamin</span>{{ $k->penjamin->nama }}</div>
            <div class="flex"><span class="w-28 text-slate-500">Selesai</span>{{ $order->selesai_at?->format('d/m/Y H:i') }}</div>
        </div>
        @if($order->catatan_klinis)<div class="mt-2 text-xs"><span class="text-slate-500">Keterangan klinis:</span> {{ $order->catatan_klinis }}</div>@endif

        @if($order->jenis === 'lab')
            <table class="mt-5 w-full text-xs">
                <thead><tr class="border-b-2 border-slate-800 text-left"><th class="py-1.5">Pemeriksaan</th><th class="py-1.5">Hasil</th><th></th><th class="py-1.5">Satuan</th><th class="py-1.5">Nilai rujukan</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($order->items as $item)
                    @if(isset($item->hasil['parameter']))
                        <tr><td colspan="5" class="pt-2 font-bold">{{ $item->tindakan->nama }}</td></tr>
                        @foreach($item->hasil['parameter'] as $par)
                            <tr><td class="py-1 pl-3">{{ $par['nama'] }}</td><td @class(['py-1', 'font-bold' => $par['flag']])>{{ $par['nilai'] }}</td><td class="font-bold">{{ $par['flag'] }}</td><td>{{ $par['satuan'] }}</td><td>{{ $par['rujukan'] }}</td></tr>
                        @endforeach
                    @else
                        <tr><td class="py-1 font-bold">{{ $item->tindakan->nama }}</td><td class="py-1" colspan="4">{{ $item->hasil['nilai'] ?? '' }}</td></tr>
                    @endif
                @endforeach
                </tbody>
            </table>
            <p class="mt-2 text-[10px] text-slate-500">H = di atas nilai rujukan · L = di bawah nilai rujukan</p>
        @else
            @foreach($order->items as $item)
                <div class="mt-5">
                    <div class="border-b border-slate-300 pb-1 font-bold">{{ $item->tindakan->nama }}</div>
                    @if(filled($item->hasil['temuan'] ?? null))<div class="mt-2 whitespace-pre-line">{{ $item->hasil['temuan'] }}</div>@endif
                    @if(filled($item->hasil['kesan'] ?? null))<div class="mt-2"><b>Kesan:</b> <span class="whitespace-pre-line">{{ $item->hasil['kesan'] }}</span></div>@endif
                </div>
            @endforeach
        @endif

        @if($order->kesimpulan)<div class="mt-5 text-xs"><b>Kesimpulan:</b> {{ $order->kesimpulan }}</div>@endif

        <div class="mt-10 flex justify-end text-center text-xs">
            <div>
                <div>{{ $order->selesai_at?->translatedFormat('d F Y') }}</div>
                <div>Pemeriksa / validator</div>
                <div class="mt-14 font-bold underline">{{ $order->validator?->name }}</div>
            </div>
        </div>
    </div>
</x-layouts.print>
