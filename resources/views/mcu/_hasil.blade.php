{{-- Ringkasan hasil lab & radiologi kunjungan MCU (dipakai di lembar MCU dan surat hasil). --}}
@foreach($orders as $o)
    <div class="mb-3">
        <div class="mb-1 flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-slate-500">
            {{ $o->jenisLabel() }} · {{ $o->no_order }}
            @unless($cetak ?? false)<x-badge :color="\App\Models\OrderPenunjang::STATUS[$o->status][1] ?? 'slate'">{{ \App\Models\OrderPenunjang::STATUS[$o->status][0] ?? $o->status }}</x-badge>@endunless
        </div>
        @if($o->status !== 'selesai')
            <p class="text-xs text-slate-400">{{ $o->items->pluck('tindakan.nama')->join(', ') }} — hasil belum divalidasi.</p>
        @else
            <table class="w-full text-xs">
                <tbody class="divide-y divide-slate-100">
                @foreach($o->items as $item)
                    @if(isset($item->hasil['parameter']))
                        <tr><td colspan="4" class="pt-1.5 font-semibold">{{ $item->tindakan->nama }}</td></tr>
                        @foreach($item->hasil['parameter'] as $par)
                            <tr><td class="py-0.5 pl-3">{{ $par['nama'] }}</td><td @class(['font-bold text-rose-600' => $par['flag']])>{{ $par['nilai'] }} {{ $par['flag'] }}</td><td class="text-slate-500">{{ $par['satuan'] }}</td><td class="text-slate-400">{{ $par['rujukan'] }}</td></tr>
                        @endforeach
                    @elseif($o->jenis === 'rad')
                        <tr><td class="py-1 align-top font-semibold">{{ $item->tindakan->nama }}</td><td colspan="3">@if(filled($item->hasil['kesan'] ?? null))<b>Kesan:</b> {{ $item->hasil['kesan'] }}@else{{ $item->hasil['temuan'] ?? '' }}@endif</td></tr>
                    @else
                        <tr><td class="py-1 font-semibold">{{ $item->tindakan->nama }}</td><td colspan="3">{{ $item->hasil['nilai'] ?? '' }}</td></tr>
                    @endif
                @endforeach
                </tbody>
            </table>
            @if($o->kesimpulan)<p class="mt-1 text-xs"><b>Kesimpulan:</b> {{ $o->kesimpulan }}</p>@endif
        @endif
    </div>
@endforeach
