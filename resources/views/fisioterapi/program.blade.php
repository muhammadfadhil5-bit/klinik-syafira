@php
    $baru = ! $program->exists;
    $icd = $program->icd10 ? ['id' => $program->icd10->id, 'kode' => $program->icd10->kode, 'nama' => $program->icd10->nama] : null;
    if (old('icd10_id') && ! $icd) { $i = \App\Models\Icd10::find(old('icd10_id')); $icd = $i ? ['id' => $i->id, 'kode' => $i->kode, 'nama' => $i->nama] : null; }
    $dipilih = collect(old('modalitas', $program->modalitas ?? []))->map(fn ($v) => (int) $v)->all();
    $pasienAwal = $pasien ? ['id' => $pasien->id, 'no_rm' => $pasien->no_rm, 'nama' => $pasien->nama, 'umur' => $pasien->umur] : null;
@endphp
<x-layouts.app :title="$baru ? 'Program fisioterapi baru' : 'Ubah program fisioterapi'">
    <a href="{{ $baru ? route('fisioterapi.index') : route('fisioterapi.show', $program) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Fisioterapi</a>
    <x-page-header :title="$baru ? 'Program fisioterapi baru' : 'Ubah program — '.$pasien->nama" subtitle="Asesmen awal, diagnosa & tujuan fisioterapi, serta modalitas yang diberikan tiap sesi." />

    <form method="POST" action="{{ $baru ? route('fisioterapi.store') : route('fisioterapi.update', $program) }}" class="grid gap-6 xl:grid-cols-3"
          x-data="{ pasien: @js($pasienAwal), icd: @js($icd) }">
        @csrf @unless($baru) @method('PUT') @endunless
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Pasien & rujukan</div></div>
                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <span class="label">Pasien <span class="text-rose-500">*</span></span>
                        @if($baru)
                            <div x-show="!pasien" x-data="lookup('{{ route('lookup.pasien') }}')" class="relative">
                                <input x-model="q" @input.debounce.300ms="search" @click.outside="open=false" class="input" placeholder="Cari nama / No. RM / NIK" autocomplete="off">
                                <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-72 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                    <template x-for="p in items" :key="p.id">
                                        <button type="button" @click="pasien = p; open = false" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-brand-50">
                                            <span class="font-mono text-xs font-bold text-brand-700" x-text="p.no_rm"></span><span class="min-w-0 flex-1 truncate text-sm font-semibold" x-text="p.nama + ' · ' + p.umur"></span>
                                        </button>
                                    </template>
                                    <div x-show="!items.length" class="px-3 py-3 text-sm text-slate-500">Tidak ditemukan — daftarkan dulu di Data Pasien.</div>
                                </div>
                            </div>
                        @endif
                        <template x-if="pasien">
                            <div class="flex items-center gap-3 rounded-xl bg-brand-50 p-3 ring-1 ring-brand-200">
                                <input type="hidden" name="pasien_id" :value="pasien.id">
                                <div class="min-w-0 flex-1"><div class="truncate font-bold" x-text="pasien.nama"></div><div class="text-xs text-slate-500" x-text="'RM ' + pasien.no_rm + ' · ' + pasien.umur"></div></div>
                                @if($baru)<button type="button" @click="pasien=null" class="btn btn-ghost btn-sm"><x-icon name="x" class="size-4" /></button>@endif
                            </div>
                        </template>
                        @error('pasien_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <x-field name="dokter_id" label="Dokter perujuk / penanggung jawab" type="select" :options="$dokters->mapWithKeys(fn ($d) => [$d->id => $d->nama.' — '.$d->poli->nama])->prepend('— Pilih dokter —', '')->all()" :value="$program->dokter_id" required />
                    <x-field name="mulai" label="Mulai program" type="date" :value="$program->mulai?->format('Y-m-d')" :max="today()->toDateString()" required />
                    <x-field name="diagnosa_medis" label="Diagnosa medis (dari dokter)" :value="$program->diagnosa_medis" required placeholder="mis. Low back pain e.c. HNP L4–L5" />
                    <div>
                        <span class="label">Kode ICD-10</span>
                        <div x-show="!icd" x-data="lookup('{{ route('lookup.icd10') }}')" class="relative">
                            <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" class="input" placeholder="Cari kode / nama, mis. M54.5">
                            <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                <template x-for="d in items" :key="d.id"><button type="button" @click="icd = d; open=false" class="flex w-full gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50"><b class="w-14 font-mono text-brand-700" x-text="d.kode"></b><span x-text="d.nama"></span></button></template>
                            </div>
                        </div>
                        <template x-if="icd">
                            <div class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 text-sm"><input type="hidden" name="icd10_id" :value="icd.id">
                                <b class="font-mono text-brand-700" x-text="icd.kode"></b><span class="flex-1 truncate" x-text="icd.nama"></span>
                                <button type="button" @click="icd=null" class="text-slate-400 hover:text-rose-600"><x-icon name="x" class="size-4" /></button></div>
                        </template>
                        <p class="hint">Dipakai sebagai diagnosa tiap sesi (SATUSEHAT & laporan).</p>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Asesmen awal fisioterapi</div></div>
                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <x-field name="keluhan" label="Keluhan utama & riwayat" type="textarea" rows="2" :value="$program->keluhan" required class="sm:col-span-2" placeholder="mis. Nyeri pinggang menjalar ke tungkai kiri sejak 2 bulan, memberat saat duduk lama" />
                    <div x-data="{ v: @js(old('vas_awal', $program->vas_awal)) }">
                        <label class="label" for="f_vas_awal">Nyeri (VAS 0–10)</label>
                        <div class="flex items-center gap-3"><input id="f_vas_awal" type="range" min="0" max="10" name="vas_awal" x-model="v" class="flex-1 accent-brand-600">
                            <span class="w-10 rounded-lg bg-slate-100 py-1 text-center font-bold" x-text="v ?? '—'"></span></div>
                    </div>
                    <div></div>
                    <x-field name="rom" label="Lingkup gerak sendi (ROM)" type="textarea" rows="2" :value="$program->rom" placeholder="mis. Fleksi lumbal 40° (N 60°), SLR kiri 45° nyeri" />
                    <x-field name="kekuatan_otot" label="Kekuatan otot (MMT 0–5)" type="textarea" rows="2" :value="$program->kekuatan_otot" placeholder="mis. Ekstensor punggung 4, dorsofleksi kaki kiri 4" />
                    <x-field name="pemeriksaan_khusus" label="Pemeriksaan khusus" type="textarea" rows="2" :value="$program->pemeriksaan_khusus" class="sm:col-span-2" placeholder="mis. Lasègue (+) kiri, Patrick (−)" />
                    <x-field name="diagnosa_fisio" label="Diagnosa fisioterapi" type="textarea" rows="2" :value="$program->diagnosa_fisio" required class="sm:col-span-2" placeholder="Gangguan fungsi, keterbatasan aktivitas & partisipasi, mis. Gangguan gerak & fungsi lumbal akibat nyeri; keterbatasan duduk > 30 menit dan membungkuk" />
                    <x-field name="tujuan" label="Tujuan terapi" type="textarea" rows="2" :value="$program->tujuan" class="sm:col-span-2" placeholder="Jangka pendek: nyeri VAS ≤ 3. Jangka panjang: kembali bekerja tanpa keluhan" />
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Rencana terapi</div></div>
                <div class="card-body space-y-4">
                    <div>
                        <span class="label">Modalitas bawaan tiap sesi</span>
                        <div class="space-y-1.5">
                            @forelse($katalog as $t)
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:ring-brand-300">
                                    <input type="checkbox" name="modalitas[]" value="{{ $t->id }}" class="rounded text-brand-600" @checked(in_array($t->id, $dipilih, true))>
                                    <span class="flex-1">{{ $t->nama }}</span><span class="text-xs text-slate-400">{{ number_format($t->tarif, 0, ',', '.') }}</span>
                                </label>
                            @empty
                                <p class="text-sm text-slate-500">Belum ada tindakan kategori "Fisioterapi" di master tindakan.</p>
                            @endforelse
                        </div>
                        <p class="hint">Tetap bisa diubah saat mencatat tiap sesi. Tarif mengikuti penjamin pasien.</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <x-field name="rencana_sesi" label="Rencana sesi" type="number" min="1" max="60" :value="$program->rencana_sesi" required />
                        <x-field name="frekuensi" label="Frekuensi" :value="$program->frekuensi" placeholder="2× / minggu" />
                    </div>
                </div>
            </div>
            <button class="btn btn-primary w-full py-3"><x-icon name="check" class="size-4" /> {{ $baru ? 'Buat program' : 'Simpan perubahan' }}</button>
        </div>
    </form>
</x-layouts.app>
