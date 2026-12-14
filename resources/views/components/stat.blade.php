@props(['label', 'value', 'icon', 'color' => 'brand', 'sub' => null, 'href' => null])
@php
$c = ['brand' => 'bg-brand-50 text-brand-600', 'amber' => 'bg-amber-50 text-amber-600', 'emerald' => 'bg-emerald-50 text-emerald-600',
      'sky' => 'bg-sky-50 text-sky-600', 'violet' => 'bg-violet-50 text-violet-600', 'rose' => 'bg-rose-50 text-rose-600', 'slate' => 'bg-slate-100 text-slate-600', 'indigo' => 'bg-indigo-50 text-indigo-600'][$color] ?? 'bg-slate-100 text-slate-600';
@endphp
<{{ $href ? 'a href='.$href : 'div' }} class="card group flex items-start gap-4 p-5 {{ $href ? 'transition hover:-translate-y-0.5 hover:shadow-md' : '' }}">
    <div class="grid size-11 shrink-0 place-items-center rounded-xl {{ $c }}"><x-icon :name="$icon" class="size-5.5" /></div>
    <div class="min-w-0">
        <div class="text-[13px] font-medium text-slate-500">{{ $label }}</div>
        <div class="mt-0.5 truncate text-2xl font-extrabold tracking-tight text-slate-800">{{ $value }}</div>
        @if($sub)<div class="mt-0.5 text-xs text-slate-400">{{ $sub }}</div>@endif
    </div>
</{{ $href ? 'a' : 'div' }}>
