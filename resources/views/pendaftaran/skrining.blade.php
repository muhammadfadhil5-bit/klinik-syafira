{{--
    Skrining visual pasien di loket (wajib sebelum mendaftar / check-in). Hasilnya hanya penanda; nomor antrean tetap berurutan.
    Berada di dalam x-data form pendaftaran (variabel `pasien`, `skriningDiisi`).
--}}
@php
    use App\Models\Skrining;
    $dipilih = (string) old('skrining_visual');
@endphp
<fieldset x-show="pasien" x-cloak class="rounded-xl ring-1 ring-slate-200">
    <legend class="sr-only">Skrining visual pasien</legend>
    <div class="border-b border-slate-100 px-4 py-3">
        <div class="text-sm font-bold text-slate-800">Pilih Skrining Visual Pasien <span class="text-rose-500">*wajib</span></div>
        <div class="text-[11px] text-slate-500">Hasil skrining menjadi penanda untuk perawat &amp; dokter; urutan antrean tidak berubah.</div>
    </div>
    <div class="space-y-2 p-4">
        @foreach(Skrining::VISUAL as $nilai => [$label, , $warna])
            <label @class([
                'flex cursor-pointer items-start gap-3 rounded-xl px-3 py-2.5 text-sm ring-1 ring-slate-200 has-checked:font-semibold',
                'has-checked:bg-emerald-50 has-checked:ring-emerald-400' => $warna === 'emerald',
                'has-checked:bg-violet-50 has-checked:ring-violet-400' => $warna === 'violet',
                'has-checked:bg-rose-50 has-checked:ring-rose-500' => $warna === 'rose',
            ])>
                <input type="radio" name="skrining_visual" value="{{ $nilai }}" @checked($dipilih === (string) $nilai)
                       x-on:change="skriningDiisi = true; visualGawat = {{ $nilai === 3 ? 'true' : 'false' }}" class="mt-0.5 border-slate-300 text-brand-600">
                <span><b>{{ $nilai }}.</b> {{ $label }}</span>
            </label>
        @endforeach
        <div x-show="visualGawat" x-cloak class="rounded-lg bg-rose-600 px-3 py-2 text-xs font-bold text-white">
            Pasien GAWAT DARURAT — segera antar ke perawat/dokter atau rujuk ke IGD. Jangan menunggu antrean.
        </div>
        @error('skrining_visual')<p class="error">{{ $message }}</p>@enderror
    </div>
</fieldset>
