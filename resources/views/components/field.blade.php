@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'options' => null, 'placeholder' => null])
@php $id = 'f_'.str_replace(['[', ']', '.'], '_', $name); $err = $errors->first(str_replace(['[', ']'], ['.', ''], $name)); @endphp
<div {{ $attributes->only('class') }}>
    @if($label)<label for="{{ $id }}" class="label">{{ $label }} @if($required)<span class="text-rose-500">*</span>@endif</label>@endif
    @if($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" @class(['input', 'input-error' => $err]) {{ $attributes->except('class') }}>
            @foreach($options as $k => $v)<option value="{{ $k }}" @selected((string) old($name, $value) === (string) $k)>{{ $v }}</option>@endforeach
        </select>
    @elseif($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="3" placeholder="{{ $placeholder }}" @class(['input', 'input-error' => $err]) {{ $attributes->except('class') }}>{{ old($name, $value) }}</textarea>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $value) }}" placeholder="{{ $placeholder }}" @class(['input', 'input-error' => $err]) {{ $attributes->except('class') }}>
    @endif
    @if($hint)<p class="hint">{{ $hint }}</p>@endif
    @if($err)<p class="error">{{ $err }}</p>@endif
</div>
