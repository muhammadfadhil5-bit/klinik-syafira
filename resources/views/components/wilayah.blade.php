{{-- Dropdown Kelurahan/Desa dari master wilayah Kemendagri: ketik minimal 3 huruf, yang tersimpan kodenya. --}}
@props(['name', 'label' => null, 'value' => null])
@php $dot = str_replace(['[', ']'], ['.', ''], $name); $kode = old($dot, $value); @endphp
<div x-data="wilayahPilih(@js($kode), @js(\App\Models\Wilayah::label($kode)), '{{ route('lookup.wilayah') }}')" class="relative" @click.outside="buka = false">
    @if($label)<label class="label" for="w_{{ $name }}">{{ $label }}</label>@endif
    <input type="hidden" name="{{ $name }}" :value="kode">
    <input id="w_{{ $name }}" x-model="teks" @input.debounce.300ms="cari()" @focus="if (items.length) buka = true" class="input @error($dot) input-error @enderror" placeholder="Ketik minimal 3 huruf nama kelurahan/desa" autocomplete="off">
    <div x-show="buka" x-cloak class="absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-xl border border-slate-200 bg-white shadow-lg">
        <template x-for="w in items" :key="w.kode"><button type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-slate-50" @click="pilih(w)" x-text="w.label"></button></template>
        <div x-show="!items.length" class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan. Master wilayah diisi lewat perintah <code>wilayah:impor</code>.</div>
    </div>
    @error($dot)<p class="error">{{ $message }}</p>@enderror
</div>
