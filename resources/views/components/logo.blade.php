@props(['dark' => false, 'mode' => 'sidebar', 'pusat' => false])
@php
    // organisasi: logo & nama PT (login). outlet: logo & nama outlet aktif (layar antrean).
    // sidebar: logo outlet yang dibuka (bila ada, selain itu logo PT) + nama outlet; di mode Pusat · Manajemen logo & nama PT.
    $pemilik = $mode === 'outlet' ? \App\Models\Outlet::aktif() : \App\Models\Organisasi::utama();
    if ($mode === 'sidebar' && ! $pusat && \App\Models\Outlet::aktif()->logo_path) {
        $pemilik = \App\Models\Outlet::aktif();
    }
    $nama = $mode === 'sidebar' && ! $pusat ? \App\Models\Outlet::aktif()->nama : $pemilik->nama;
    $logoUrl = $pemilik->logo_path ? $pemilik->logoUrl() : null;
    $teksNama = $dark ? 'text-brand-200' : 'text-slate-400';
@endphp
<div class="flex min-w-0 items-center gap-2.5">
    @if($logoUrl && $pemilik->logoMelebar())
        @if($mode === 'sidebar')
            <div class="min-w-0 leading-tight">
                <div class="w-fit rounded-lg {{ $dark ? 'bg-white px-2 py-1' : '' }}">
                    <img src="{{ $logoUrl }}" alt="{{ $pemilik->nama }}" class="h-10 w-auto max-w-40 object-contain">
                </div>
                {{-- Logo milik outlet sudah memuat nama kliniknya --}}
                @unless($pemilik instanceof \App\Models\Outlet)
                    <div class="mt-0.5 max-w-40 truncate text-[10.5px] font-medium {{ $teksNama }}" title="{{ $nama }}">{{ $nama }}</div>
                @endunless
            </div>
        @else
            <div class="rounded-lg {{ $dark ? 'bg-white px-2 py-1' : '' }}">
                <img src="{{ $logoUrl }}" alt="{{ $pemilik->nama }}" class="h-10 w-auto max-w-40 object-contain">
            </div>
            <div class="text-[13px] font-extrabold tracking-tight {{ $dark ? 'text-white' : 'text-slate-800' }}">SIKLINIK</div>
        @endif
    @else
        @if($logoUrl)
            <div class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-xl {{ $dark ? 'bg-white p-0.5' : '' }}">
                <img src="{{ $logoUrl }}" alt="Logo" class="size-full shrink-0 object-contain">
            </div>
        @else
            <div class="relative grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-md shadow-brand-600/30">
                <x-icon name="heart" class="size-5" />
                <span class="absolute -right-0.5 -top-0.5 size-2.5 rounded-full bg-amber-400 ring-2 {{ $dark ? 'ring-brand-900' : 'ring-white' }}"></span>
            </div>
        @endif
        <div class="min-w-0 leading-tight">
            <div class="text-[15px] font-extrabold tracking-tight {{ $dark ? 'text-white' : 'text-slate-800' }}">SIKLINIK</div>
            <div class="max-w-40 truncate text-[10.5px] font-medium {{ $teksNama }}" title="{{ $nama }}">{{ $nama }}</div>
        </div>
    @endif
</div>
