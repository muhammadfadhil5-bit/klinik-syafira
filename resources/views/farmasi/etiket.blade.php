<x-layouts.print title="Etiket {{ $resep->no_resep }}">
    <div class="mx-auto my-6 flex max-w-md flex-wrap justify-center gap-3 print:my-0">
        @foreach($resep->items as $i)
            <div class="w-[70mm] break-inside-avoid rounded-lg border-2 border-sky-600 bg-white p-3 text-xs">
                <div class="flex items-center justify-center gap-1.5 border-b border-sky-600 pb-1 text-center font-bold text-sky-800"><x-logo-outlet class="size-5" />{{ $namaKlinik }}</div>
                <div class="mt-1 flex justify-between"><span>No. {{ $resep->no_resep }}</span><span>{{ $resep->created_at->format('d/m/Y') }}</span></div>
                <div class="mt-1 font-bold">{{ $resep->kunjungan->pasien->nama }}</div>
                <div class="my-2 text-center text-base font-black">{{ $i->aturan_pakai }}</div>
                <div class="text-center">{{ $i->obat->nama }} — {{ $i->qty }} {{ $i->obat->satuan }}</div>
                <div class="mt-1 text-center text-[10px] text-slate-500">Semoga lekas sembuh</div>
            </div>
        @endforeach
    </div>
</x-layouts.print>
