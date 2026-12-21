@props(['outlet' => null, 'class' => 'size-9'])
@php
    $cabang = $outlet ?? \App\Models\Outlet::aktif();
    $url = $cabang->logoUrl();
    // Logo memanjang: ukuran kotak dipakai sebagai tinggi saja, lebarnya mengikuti gambar
    if ($url && $cabang->logoMelebar()) {
        $class = str_replace('size-', 'h-', $class).' w-auto max-w-full';
    }
@endphp
@if($url)
    <img src="{{ $url }}" alt="Logo" {{ $attributes->merge(['class' => $class.' shrink-0 object-contain']) }}>
@endif
