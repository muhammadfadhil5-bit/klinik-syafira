@props(['outlet' => null, 'class' => 'size-9'])
@php $url = ($outlet ?? \App\Models\Outlet::aktif())->logoUrl(); @endphp
@if($url)
    <img src="{{ $url }}" alt="Logo" {{ $attributes->merge(['class' => $class.' shrink-0 object-contain']) }}>
@endif
