@props(['name', 'b', 'k', 'saran' => [], 'placeholder' => 'Ketik atau pilih saran…', 'show' => null])
{{-- Kotak isian dengan daftar saran buatan aplikasi (bukan <datalist> bawaan browser). Memakai nilai()/set() dari form asesmen. --}}
@php $q = "((nilai('$b', '$k') ?? '') + '').toLowerCase()"; @endphp
<div class="relative" x-data="{ buka: false, saran: @js(array_values($saran)) }" @click.outside="buka = false" @keydown.escape="buka = false"
     @if($show) x-show="{{ $show }}" x-cloak @endif>
    <input name="{{ $name }}" :value="nilai('{{ $b }}', '{{ $k }}') ?? ''"
           @focus="buka = true" @click="buka = true" @input="set('{{ $b }}', '{{ $k }}', $event.target.value); buka = true"
           class="input py-1.5" placeholder="{{ $placeholder }}" autocomplete="off">
    <div x-show="buka && saran.filter(s => s.toLowerCase().includes({{ $q }})).length" x-cloak
         class="absolute z-20 mt-1 max-h-48 w-full overflow-auto rounded-xl border border-slate-200 bg-white shadow-lg">
        <template x-for="s in saran.filter(s => s.toLowerCase().includes({{ $q }}))" :key="s">
            <button type="button" class="block w-full px-3 py-1.5 text-left text-sm hover:bg-slate-50"
                    @click="set('{{ $b }}', '{{ $k }}', s); buka = false" x-text="s"></button>
        </template>
    </div>
</div>
