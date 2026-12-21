@props(['dark' => false])
@php $outlet = \App\Models\Outlet::aktif(); @endphp
<div class="flex items-center gap-2.5">
    @if($outlet->logoMelebar())
        <div class="rounded-lg {{ $dark ? 'bg-white px-2 py-1' : '' }}">
            <img src="{{ $outlet->logoUrl() }}" alt="{{ $outlet->nama }}" class="h-10 w-auto max-w-40 object-contain">
        </div>
        <div class="text-[13px] font-extrabold tracking-tight {{ $dark ? 'text-white' : 'text-slate-800' }}">SIKLINIK</div>
    @else
    @if($outlet->logo_path)
        <div class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-xl {{ $dark ? 'bg-white p-0.5' : '' }}">
            <x-logo-outlet :outlet="$outlet" class="size-full" />
        </div>
    @else
        <div class="relative grid size-9 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-md shadow-brand-600/30">
            <x-icon name="heart" class="size-5" />
            <span class="absolute -right-0.5 -top-0.5 size-2.5 rounded-full bg-amber-400 ring-2 {{ $dark ? 'ring-brand-900' : 'ring-white' }}"></span>
        </div>
    @endif
    <div class="leading-tight">
        <div class="text-[15px] font-extrabold tracking-tight {{ $dark ? 'text-white' : 'text-slate-800' }}">SIKLINIK</div>
        <div class="text-[10.5px] font-medium {{ $dark ? 'text-brand-200' : 'text-slate-400' }}">{{ $outlet->nama }}</div>
    </div>
    @endif
</div>
