@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'options' => null, 'placeholder' => null])
@php $id = 'f_'.str_replace(['[', ']', '.'], '_', $name); $dot = str_replace(['[', ']'], ['.', ''], $name); $err = $errors->first($dot); @endphp
<div {{ $attributes->only('class') }}>
    @if($label)<label for="{{ $id }}" class="label">{{ $label }} @if($required)<span class="text-rose-500">*</span>@endif</label>@endif
    @if($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" @class(['input', 'input-error' => $err]) {{ $attributes->except('class') }}>
            @foreach($options as $k => $v)<option value="{{ $k }}" @selected((string) old($dot, $value) === (string) $k)>{{ $v }}</option>@endforeach
        </select>
    @elseif($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="3" placeholder="{{ $placeholder }}" @class(['input', 'input-error' => $err]) {{ $attributes->except('class') }}>{{ old($dot, $value) }}</textarea>
    @elseif($type === 'dob')
        {{-- Tanggal lahir: umur tampil otomatis saat tanggal dipilih/diketik --}}
        <div x-data="{ tgl: @js(old($dot, $value)) }" x-init="if ($refs.tgl.value) tgl = $refs.tgl.value">
            <div class="relative">
                <input x-ref="tgl" id="{{ $id }}" type="date" name="{{ $name }}" value="{{ old($dot, $value) }}" max="{{ now()->toDateString() }}"
                       @input="tgl = $event.target.value" @change="tgl = $event.target.value"
                       @class(['input pr-32', 'input-error' => $err]) {{ $attributes->except(['class', 'max']) }}>
                <span x-show="hitungUmur(tgl)" x-cloak x-text="hitungUmur(tgl)"
                      class="pointer-events-none absolute right-9 top-1/2 -translate-y-1/2 rounded-md bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700"></span>
            </div>
        </div>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($dot, $value) }}" placeholder="{{ $placeholder }}" @class(['input', 'input-error' => $err]) {{ $attributes->except('class') }}>
    @endif
    @if($hint)<p class="hint">{{ $hint }}</p>@endif
    @if($err)<p class="error">{{ $err }}</p>@endif
</div>
