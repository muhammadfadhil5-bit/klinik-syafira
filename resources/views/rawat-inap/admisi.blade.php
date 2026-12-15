<x-layouts.app title="Admisi Rawat Inap" :hideErrors="true">
    <x-page-header title="Admisi Rawat Inap" subtitle="Penerimaan pasien rawat inap: pilih tempat tidur, DPJP, dan penjamin.">
        <x-slot:actions><a href="{{ route('rawat-inap.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>
    @if($beds->isEmpty())<div class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700 ring-1 ring-rose-200">Tidak ada tempat tidur kosong.</div>@endif
    <form method="POST" action="{{ route('rawat-inap.store') }}" class="card max-w-4xl"
          x-data="{ pasien: @js($pasien ? ['id' => $pasien->id, 'nama' => $pasien->nama, 'no_rm' => $pasien->no_rm, 'penjamin_id' => $pasien->penjamin_id] : null), penjamin: @js((string) old('penjamin_id', $kunjungan?->penjamin_id ?? $pasien?->penjamin_id ?? '')) }">
        @csrf
        @if($kunjungan)<input type="hidden" name="kunjungan_id" value="{{ $kunjungan->id }}">@endif
        @if($errors->any())<div class="mx-5 mt-5 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <div class="card-body grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="label">Pasien <span class="text-rose-500">*</span></label>
                <input type="hidden" name="pasien_id" :value="pasien?.id">
                <template x-if="pasien"><div class="flex items-center justify-between rounded-xl bg-brand-50 px-4 py-3 ring-1 ring-brand-100">
                    <div><div class="font-bold" x-text="pasien.nama"></div><div class="font-mono text-xs" x-text="pasien.no_rm"></div></div>
                    @unless($kunjungan)<button type="button" @click="pasien=null" class="btn btn-ghost btn-sm">Ganti</button>@endunless</div></template>
                <div x-show="!pasien" x-data="lookup('{{ route('lookup.pasien') }}')" class="relative">
                    <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" class="input" placeholder="Cari nama / No. RM / NIK…">
                    <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                        <template x-for="p in items" :key="p.id"><button type="button" @click="pasien = p; penjamin = String(p.penjamin_id ?? ''); open=false" class="flex w-full justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50"><span x-text="p.nama"></span><span class="font-mono text-xs text-slate-500" x-text="p.no_rm"></span></button></template>
                    </div>
                </div>
                @if($kunjungan)<p class="hint">Dari kunjungan {{ $kunjungan->no_registrasi }} ({{ $kunjungan->poli->nama ?? '' }}).</p>@endif
            </div>
            <x-field name="bed_id" label="Tempat tidur" type="select" required :value="request('bed_id')"
                     :options="['' => '— pilih bed kosong —'] + $beds->mapWithKeys(fn ($b) => [$b->id => $b->ruang->nama.' · '.$b->kode.' — '.$b->ruang->kelasLabel().' '.rp($b->ruang->tarif_harian).'/hari'])->all()" />
            <x-field name="dokter_id" label="DPJP (dokter penanggung jawab)" type="select" required :value="$kunjungan?->dokter_id" :options="['' => '— pilih —'] + $dokters->pluck('nama', 'id')->all()" />
            <div><label class="label">Penjamin <span class="text-rose-500">*</span></label>
                <select name="penjamin_id" x-model="penjamin" class="input">@foreach($penjamins as $pj)<option value="{{ $pj->id }}">{{ $pj->nama }}</option>@endforeach</select></div>
            <x-field name="asal" label="Asal pasien" type="select" :options="\App\Models\RawatInap::ASAL" :value="$kunjungan ? ($kunjungan->poli?->igd ? 'igd' : ($kunjungan->poli?->vk ? 'vk' : 'poli')) : 'langsung'" />
            <x-field name="diagnosa_masuk" label="Diagnosa masuk" required class="sm:col-span-2" :value="$kunjungan?->diagnosas->map(fn ($d) => $d->icd10->kode.' '.$d->icd10->nama)->join('; ')" />
            @if($perluDiagnosaMasuk)
                <div class="sm:col-span-2" x-data="{ dx: @js(($lama = \App\Models\Icd10::find(old('icd10_masuk_id'))) ? ['id' => $lama->id, 'kode' => $lama->kode, 'nama' => $lama->nama] : null) }">
                    <label class="label">Diagnosa masuk (ICD-10) <span class="text-rose-500">*</span></label>
                    <input type="hidden" name="icd10_masuk_id" :value="dx?.id">
                    <template x-if="dx"><div class="flex items-center justify-between rounded-xl bg-brand-50 px-4 py-3 ring-1 ring-brand-100">
                        <div class="flex gap-3 text-sm"><b class="font-mono text-brand-700" x-text="dx.kode"></b><span x-text="dx.nama"></span></div>
                        <button type="button" @click="dx = null" class="btn btn-ghost btn-sm">Ganti</button></div></template>
                    <div x-show="!dx" x-data="lookup('{{ route('lookup.icd10') }}')" class="relative">
                        <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" class="input" placeholder="Cari kode / nama penyakit, mis. J18 atau pneumonia…">
                        <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                            <template x-for="d in items" :key="d.id"><button type="button" @click="dx = d; q=''; open=false" class="flex w-full gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50"><b class="w-14 font-mono text-brand-700" x-text="d.kode"></b><span x-text="d.nama"></span></button></template>
                            <div x-show="!items.length" class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan.</div>
                        </div>
                    </div>
                    <p class="hint">Pemeriksaan poli ini belum diselesaikan dokter. Diagnosa berkode ini dipakai sebagai diagnosa kunjungan poli di SATUSEHAT (wajib untuk menyelesaikan Encounter).</p>
                </div>
            @endif
            <x-field name="diet" label="Diet" placeholder="mis. Bubur rendah garam" />
            <x-field name="catatan_admisi" label="Catatan admisi" placeholder="Alergi, persetujuan umum, dll." />
            <div class="sm:col-span-2 grid gap-4 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">
                <x-field name="deposit" label="Deposit awal (Rp)" type="number" min="0" hint="Umumnya untuk pasien umum. Diterima kasir/loket." />
                <x-field name="metode_deposit" label="Metode deposit" type="select" :options="['' => '—', 'tunai' => 'Tunai', 'debit' => 'Debit', 'qris' => 'QRIS', 'transfer' => 'Transfer']" />
            </div>
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary" :disabled="!pasien"><x-icon name="check" class="size-4" /> Terima Pasien</button></div>
    </form>
</x-layouts.app>
