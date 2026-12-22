<x-layouts.app title="Setelan Outlet">
    @php $set = fn ($k) => old('setelan.'.$k, $outlet->setelan($k)); @endphp
    <x-page-header :title="'Setelan Outlet '.$outlet->kode" :subtitle="$outlet->nama.' · '.$outlet->profilLayanan()" />

    <form method="POST" action="{{ route('outlet.update', $outlet) }}" enctype="multipart/form-data" class="card max-w-3xl">
        @csrf @method('PUT')
        <div class="card-body grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2 text-xs font-bold uppercase tracking-wider text-slate-400">Kontak & logo</div>
            <x-field name="alamat" label="Alamat" type="textarea" :value="$outlet->alamat" class="sm:col-span-2" />
            <x-field name="telepon" label="Telepon" :value="$outlet->telepon" />
            <x-field name="email" label="Email" type="email" :value="$outlet->email" />
            <div class="sm:col-span-2" x-data="{ pratinjau: @js($outlet->logoUrl()), hapus: false }">
                <span class="label">Logo outlet</span>
                <div class="mt-1 flex items-center gap-4">
                    <div class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-50 ring-1 ring-slate-200">
                        <template x-if="pratinjau && !hapus"><img :src="pratinjau" alt="Logo" class="size-full object-contain"></template>
                        <template x-if="!pratinjau || hapus"><x-icon name="heart" class="size-6 text-slate-300" /></template>
                    </div>
                    <div class="space-y-1.5">
                        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="block text-sm"
                               @change="const f = $event.target.files[0]; if (f) { pratinjau = URL.createObjectURL(f); hapus = false }">
                        @if($outlet->logo_path)
                            <label class="flex items-center gap-2 text-xs text-rose-600"><input type="hidden" name="hapus_logo" value="0"><input type="checkbox" name="hapus_logo" value="1" x-model="hapus" class="size-3.5 rounded border-slate-300"> Hapus logo</label>
                        @endif
                    </div>
                </div>
                <p class="hint">PNG/JPG/WebP, maks. 1 MB. Tampil di sidebar outlet, layar antrean, invoice, dan cetakan.</p>
                @error('logo')<p class="error">{{ $message }}</p>@enderror
            </div>

            <div class="sm:col-span-2 mt-2 text-xs font-bold uppercase tracking-wider text-slate-400">Operasional</div>
            <x-field name="setelan[biaya_admin]" label="Biaya administrasi per kunjungan (Rp)" type="number" min="0" :value="$set('biaya_admin')" required />
            <div class="grid grid-cols-2 gap-3">
                <x-field name="setelan[jam_buka]" label="Jam buka" type="time" :value="$set('jam_buka')" />
                <x-field name="setelan[jam_tutup]" label="Jam tutup" type="time" :value="$set('jam_tutup')" />
            </div>
            <x-field name="setelan[catatan_invoice]" label="Catatan di kwitansi" :value="$set('catatan_invoice')" class="sm:col-span-2" />
            <div class="rounded-xl border border-slate-200 p-3 sm:col-span-2">
                <label class="flex items-center gap-2 text-sm font-semibold"><input type="hidden" name="setelan[modul_booking]" value="0">
                    <input type="checkbox" name="setelan[modul_booking]" value="1" class="size-4 rounded border-slate-300 text-brand-600" @checked(old('setelan.modul_booking', $outlet->modul('booking')))> Booking online pasien</label>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <x-field name="setelan[booking_maks_hari]" label="Booking maksimal (hari ke depan)" type="number" min="1" max="90" :value="$set('booking_maks_hari')" />
                    <div><span class="label">Tautan booking pasien</span><input readonly value="{{ route('booking.form', $outlet->kode) }}" class="input font-mono text-xs" onclick="this.select()"></div>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
            <p class="text-xs text-slate-500">Nama, jenis, layanan, kredensial BPJS/SATUSEHAT, hibrid, dan markup apotek diatur administrator pusat.</p>
            <button class="btn btn-primary">Simpan Setelan</button>
        </div>
    </form>
</x-layouts.app>
