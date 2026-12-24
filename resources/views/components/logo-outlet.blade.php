@props(['outlet' => null, 'class' => 'size-9'])
@php
    $cabang = $outlet ?? \App\Models\Outlet::aktif();
    $url = $cabang->logoUrl();
    // Logo memanjang: ukuran kotak dipakai sebagai tinggi saja, lebarnya mengikuti gambar
    if ($url && $cabang->logoMelebar()) {
        // Ditulis utuh supaya kelas tingginya ikut dibuat Tailwind
        $tinggi = ['size-6' => 'h-6', 'size-9' => 'h-9', 'size-10' => 'h-10', 'size-12' => 'h-12', 'size-full' => 'h-full'];
        $class = ($tinggi[$class] ?? $class).' w-auto max-w-full';
    }
@endphp
@if($url)
    <img src="{{ $url }}" alt="Logo" {{ $attributes->merge(['class' => $class.' shrink-0 object-contain']) }}>
@endif
