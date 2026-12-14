<x-booking-layout :outlet="$outlet" title="Booking Pendaftaran">
    @php
        $hariPertama = now()->format('H:i') >= '20:00' ? today()->addDay() : today();
        $tanggalPilihan = collect(range(0, $maksHari))->map(fn ($i) => today()->addDays($i))->filter(fn ($d) => ! $d->isSunday() && $d->gte($hariPertama))->values();
    @endphp
    <div x-data="{
            jenis: @js(old('jenis_pasien', 'lama')),
            tanggal: @js(old('tanggal', $tanggalPilihan->first()?->toDateString())),
            poli: @js(old('poli_id', '')), dokter: @js(old('dokter_id', '')), dokters: [], memuat: false,
            async muat() {
                this.dokters = [];
                if (!this.poli || !this.tanggal) return;
                this.memuat = true;
                const r = await fetch(@js(route('booking.dokter', $outlet->kode)) + '?poli_id=' + this.poli + '&tanggal=' + this.tanggal, { headers: { Accept: 'application/json' } });
                this.dokters = await r.json();
                this.memuat = false;
                if (!this.dokters.some(d => d.id == this.dokter && d.sisa > 0)) { const ada = this.dokters.filter(d => d.sisa > 0); this.dokter = ada.length === 1 ? ada[0].id : '' }
            } }"
         x-init="muat(); $watch('poli', () => muat()); $watch('tanggal', () => muat())">

        <form method="POST" action="{{ route('booking.store', $outlet->kode) }}" class="card">
            @csrf
            <div class="card-head"><div class="card-title">Booking pendaftaran online</div></div>
            <div class="card-body space-y-5">
                @if($errors->any())
                    <div class="rounded-xl bg-rose-50 p-3 text-sm text-rose-800 ring-1 ring-rose-200">{{ $errors->first() }}</div>
                @endif

                {{-- 1. Pasien --}}
                <fieldset class="space-y-3">
                    <legend class="label">1. Data pasien</legend>
                    <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                        @foreach(['lama' => 'Pernah berobat', 'baru' => 'Pasien baru'] as $v => $l)
                            <label class="cursor-pointer rounded-lg py-2 text-center has-checked:bg-white has-checked:text-brand-700 has-checked:shadow-sm">
                                <input type="radio" name="jenis_pasien" value="{{ $v }}" x-model="jenis" class="sr-only">{{ $l }}</label>
                        @endforeach
                    </div>
                    <div x-show="jenis === 'lama'"><x-field name="identitas" label="No. RM atau NIK" :value="old('identitas')" placeholder="mis. A-000123 atau 16 digit NIK" /></div>
                    <div x-show="jenis === 'baru'" x-cloak class="grid gap-3 sm:grid-cols-2">
                        <x-field name="nik" label="NIK" :value="old('nik')" inputmode="numeric" maxlength="16" />
                        <x-field name="nama" label="Nama lengkap" :value="old('nama')" />
                        <x-field name="jenis_kelamin" label="Jenis kelamin" type="select" :options="['' => '— pilih —', 'L' => 'Laki-laki', 'P' => 'Perempuan']" :value="old('jenis_kelamin')" />
                        <x-field name="alamat" label="Alamat" :value="old('alamat')" />
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="tanggal_lahir" label="Tanggal lahir" type="dob" :value="old('tanggal_lahir')" required />
                        <x-field name="telepon" label="No. HP / WhatsApp" :value="old('telepon')" inputmode="tel" required />
                    </div>
                </fieldset>

                {{-- 2. Jadwal --}}
                <fieldset class="space-y-3">
                    <legend class="label">2. Tanggal &amp; poli</legend>
                    <div class="flex gap-2 overflow-x-auto pb-1">
                        @foreach($tanggalPilihan as $d)
                            <label class="shrink-0 cursor-pointer rounded-xl px-3 py-2 text-center ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:ring-2 has-checked:ring-brand-500">
                                <input type="radio" name="tanggal" value="{{ $d->toDateString() }}" x-model="tanggal" class="sr-only">
                                <div class="text-[11px] text-slate-500">{{ $d->isToday() ? 'Hari ini' : ($d->isTomorrow() ? 'Besok' : $d->translatedFormat('D')) }}</div>
                                <div class="text-sm font-bold">{{ $d->translatedFormat('d M') }}</div>
                            </label>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($polis as $p)
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2.5 text-sm ring-1 ring-slate-200 has-checked:bg-{{ $p->warna }}-50 has-checked:ring-2 has-checked:ring-{{ $p->warna }}-400">
                                <input type="radio" name="poli_id" value="{{ $p->id }}" x-model="poli" class="sr-only">
                                <span class="grid size-7 place-items-center rounded-lg bg-{{ $p->warna }}-100 text-xs font-extrabold text-{{ $p->warna }}-700">{{ $p->kode }}</span>
                                <span class="font-semibold">{{ $p->nama }}@if($p->eksekutif)<span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-amber-800">Eksekutif</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                    <div x-show="poli" x-cloak class="space-y-2">
                        <span class="label">Dokter</span>
                        <p x-show="memuat" class="text-sm text-slate-500">Memuat jadwal…</p>
                        <template x-for="d in dokters" :key="d.id">
                            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:ring-2 has-checked:ring-brand-500"
                                   :class="d.sisa < 1 && 'cursor-not-allowed opacity-50'">
                                <span class="flex items-center gap-2"><input type="radio" name="dokter_id" :value="d.id" x-model="dokter" :disabled="d.sisa < 1" class="text-brand-600">
                                    <span><span class="font-semibold" x-text="d.nama"></span><span class="block text-xs text-slate-500" x-text="d.jam ? 'Praktek ' + d.jam : ''"></span></span></span>
                                <span class="text-xs font-semibold" :class="d.sisa > 0 ? 'text-emerald-700' : 'text-rose-600'" x-text="d.sisa > 0 ? 'Sisa ' + d.sisa : 'Penuh'"></span>
                            </label>
                        </template>
                        <p x-show="!memuat && !dokters.length" class="text-sm text-slate-500">Belum ada dokter di poli ini.</p>
                    </div>
                </fieldset>

                {{-- 3. Lainnya --}}
                <fieldset class="space-y-3">
                    <legend class="label">3. Cara bayar &amp; keluhan</legend>
                    <x-field name="penjamin_id" label="Cara bayar" type="select" :options="$penjamins->pluck('nama', 'id')->all()" :value="old('penjamin_id')" hint="Peserta BPJS silakan mengambil antrean lewat aplikasi Mobile JKN." />
                    <x-field name="keluhan" label="Keluhan (opsional)" type="textarea" rows="2" :value="old('keluhan')" />
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="setuju" value="1" class="mt-0.5 rounded border-slate-300 text-brand-600" @checked(old('setuju'))>
                        <span>Data yang saya isi benar. Saya akan datang dan check-in di loket paling lambat 15 menit sebelum jam praktek; booking yang tidak check-in pada hari tersebut otomatis batal.</span></label>
                </fieldset>
            </div>
            <div class="border-t border-slate-100 p-5">
                <button class="btn btn-primary w-full py-3" :disabled="!poli || !dokter || !tanggal"><x-icon name="ticket" class="size-4" /> Booking sekarang</button>
            </div>
        </form>
    </div>

    <form method="POST" action="{{ route('booking.cek', $outlet->kode) }}" class="card mt-4">
        @csrf
        <div class="card-head"><div class="card-title">Cek / batalkan booking</div></div>
        <div class="card-body grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <x-field name="kode_booking" label="Kode booking" placeholder="8 karakter" />
            <x-field name="tanggal_lahir" label="Tanggal lahir pasien" type="dob" />
            <button class="btn btn-secondary">Cek</button>
        </div>
    </form>
</x-booking-layout>
