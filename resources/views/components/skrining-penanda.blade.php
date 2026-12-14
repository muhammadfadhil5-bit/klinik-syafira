@props(['skrining' => null])
@if($skrining && ($tanda = $skrining->penanda()))
    <div {{ $attributes->merge(['class' => 'flex flex-wrap gap-1']) }}>
        @foreach($tanda as [$label, $warna])
            <x-badge :color="$warna">{{ $label }}</x-badge>
        @endforeach
    </div>
@endif
