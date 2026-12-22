{{-- Foto dokumen peserta (KTP/KIS/KK/foto). Tangkap = kamera perangkat, Cari = unggah berkas, Hapus. Disimpan di disk privat saat form disubmit. --}}
@props(['jenis', 'label', 'pasien' => null])
@php $ada = $pasien?->exists && $pasien->dokumens->firstWhere('jenis', $jenis); @endphp
<div x-data="fotoDokumen(@js($ada ? route('pasien.dokumen', [$pasien, $jenis]) : null))" class="rounded-xl p-3 ring-1 ring-slate-200">
    <div class="label">{{ $label }}</div>
    <input type="file" name="dok_{{ $jenis }}" accept="image/jpeg,image/png" class="hidden" x-ref="berkas" @change="dariBerkas($event)">
    <input type="hidden" name="hapus_{{ $jenis }}" :value="hapus ? 1 : 0">
    <img x-show="src" x-cloak :src="src" alt="{{ $label }}" class="mb-2 h-24 rounded-lg object-cover ring-1 ring-slate-200">
    <div class="flex flex-wrap gap-2">
        <button type="button" class="btn btn-secondary btn-sm" @click="bukaKamera()">Tangkap</button>
        <button type="button" class="btn btn-secondary btn-sm" @click="$refs.berkas.click()">Cari</button>
        <button type="button" class="btn btn-ghost btn-sm text-rose-600" x-show="src" x-cloak @click="hapusFoto()">Hapus</button>
    </div>
    <p x-show="pesan" x-cloak class="error mt-1" x-text="pesan"></p>
    @error('dok_'.$jenis)<p class="error mt-1">{{ $message }}</p>@enderror
    <div x-show="kamera" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-slate-900/70 p-4" @keydown.escape.window="tutupKamera()">
        <div class="w-full max-w-md rounded-2xl bg-white p-4 shadow-xl">
            <video x-ref="video" autoplay playsinline muted class="w-full rounded-xl bg-slate-900"></video>
            <div class="mt-3 flex justify-end gap-2">
                <button type="button" class="btn btn-ghost" @click="tutupKamera()">Batal</button>
                <button type="button" class="btn btn-primary" @click="ambil()">Ambil gambar</button>
            </div>
        </div>
    </div>
</div>
