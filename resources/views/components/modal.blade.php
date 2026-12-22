@props(['closeUrl' => null, 'open' => true, 'label' => 'Pop-up'])
<div x-data="{
        open: @js((bool) $open),
        tutup() { @if($closeUrl) window.location.href = @js($closeUrl); @else this.open = false; @endif },
     }"
     x-init="$nextTick(() => open && $el.querySelector('input:not([type=hidden]), select, textarea')?.focus())"
     x-show="open" x-cloak
     @keydown.escape.window="tutup()"
     class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 p-2 sm:p-6"
     role="dialog" aria-modal="true" aria-label="{{ $label }}">
    <div class="mx-auto w-full max-w-2xl" @click.outside="tutup()">
        {{ $slot }}
    </div>
</div>
