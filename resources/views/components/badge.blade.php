@props(['color' => 'slate'])
@php
$map = [
  'slate' => 'bg-slate-100 text-slate-600', 'amber' => 'bg-amber-100 text-amber-700', 'sky' => 'bg-sky-100 text-sky-700',
  'violet' => 'bg-violet-100 text-violet-700', 'pink' => 'bg-pink-100 text-pink-700', 'orange' => 'bg-orange-100 text-orange-700',
  'emerald' => 'bg-emerald-100 text-emerald-700', 'rose' => 'bg-rose-100 text-rose-700', 'teal' => 'bg-teal-100 text-teal-700',
  'indigo' => 'bg-indigo-100 text-indigo-700', 'brand' => 'bg-brand-100 text-brand-700',
];
@endphp
<span {{ $attributes->merge(['class' => 'badge '.($map[$color] ?? $map['slate'])]) }}>{{ $slot }}</span>
