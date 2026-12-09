@props(['dark' => false])
<div class="flex items-center gap-2.5">
    <div class="relative grid size-9 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-md shadow-brand-600/30">
        <x-icon name="heart" class="size-5" />
        <span class="absolute -right-0.5 -top-0.5 size-2.5 rounded-full bg-amber-400 ring-2 {{ $dark ? 'ring-brand-900' : 'ring-white' }}"></span>
    </div>
    <div class="leading-tight">
        <div class="text-[15px] font-extrabold tracking-tight {{ $dark ? 'text-white' : 'text-slate-800' }}">SIKLINIK</div>
        <div class="text-[10.5px] font-medium {{ $dark ? 'text-brand-200' : 'text-slate-400' }}">{{ \App\Models\Outlet::aktif()->nama }}</div>
    </div>
</div>
