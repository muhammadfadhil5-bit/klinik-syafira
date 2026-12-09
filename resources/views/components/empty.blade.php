@props(['icon' => 'layers', 'text' => 'Belum ada data.'])
<div class="flex flex-col items-center justify-center gap-2 px-6 py-14 text-center">
    <div class="grid size-12 place-items-center rounded-2xl bg-slate-100 text-slate-400"><x-icon :name="$icon" /></div>
    <p class="text-sm text-slate-500">{{ $text }}</p>
    {{ $slot }}
</div>
