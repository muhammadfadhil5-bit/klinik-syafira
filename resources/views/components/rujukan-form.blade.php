@props(['kunjungan'])
@php
    use App\Models\Rujukan;
    $r = $kunjungan->rujukan;
    $isBpjs = $kunjungan->bpjs_status !== null;
    $old = old('rujukan', []);
    $v = fn ($k, $d = null) => $old[$k] ?? $r?->{$k} ?? $d;
    $init = [
        'jenis' => $v('jenis', 'spesialis') === 'manual' ? 'spesialis' : $v('jenis', 'spesialis'),
        'tgl' => $old['tgl_est_rujuk'] ?? $r?->tgl_est_rujuk?->format('Y-m-d') ?? $kunjungan->tanggal->format('Y-m-d'),
        'kd_spesialis' => $v('kd_spesialis', ''), 'nm_spesialis' => $v('nm_spesialis', ''),
        'kd_subspesialis' => $v('kd_subspesialis', ''), 'nm_subspesialis' => $v('nm_subspesialis', ''),
        'kd_sarana' => $v('kd_sarana', ''), 'nm_sarana' => $v('nm_sarana', ''),
        'kd_khusus' => $v('kd_khusus', ''), 'nm_khusus' => $v('nm_khusus', ''),
        'kd_ppk' => $v('kd_ppk', ''), 'nm_ppk' => $v('nm_ppk', ''), 'alamat_ppk' => $v('alamat_ppk', ''), 'telp_ppk' => $v('telp_ppk', ''),
        'kd_tacc' => (string) $v('kd_tacc', -1), 'alasan_tacc' => $v('alasan_tacc', ''),
    ];
    $errs = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'rujukan'))->flatten();
@endphp

<div class="card" x-data="rujukanForm(@js($init), {
        ref: '{{ url('bpjs/ref-rujukan') }}', faskes: '{{ route('bpjs.faskes-rujukan', $kunjungan) }}',
        bpjs: {{ $isBpjs ? 'true' : 'false' }}, alasanTacc: @js(Rujukan::ALASAN_TACC) })">
    <div class="card-head">
        <div class="card-title">Rujukan lanjut ke rumah sakit</div>
        @if($r)
            @php [$sl, $sc] = $r->statusLabel(); @endphp
            <div class="flex items-center gap-2">
                <x-badge :color="$sc">{{ $sl }}</x-badge>
                @if($r->no_rujukan)<span class="font-mono text-xs text-slate-500">{{ $r->no_rujukan }}</span>@endif
            </div>
        @endif
    </div>
    <div class="card-body space-y-4">
        @if($errs->isNotEmpty())
            <div class="rounded-xl bg-rose-50 px-3 py-2 text-sm text-rose-700 ring-1 ring-rose-200">@foreach($errs as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif
        @if($r?->error)<div class="rounded-xl bg-rose-50 px-3 py-2 text-xs text-rose-700 ring-1 ring-rose-200">{{ $r->error }}</div>@endif

        <div>
            <label class="label">Dirujuk untuk <span class="text-rose-500">*</span></label>
            <select class="input" name="rujukan[tujuan_perawatan]">
                <option value="">— pilih —</option>
                @foreach(['rawat_jalan' => 'Rawat jalan', 'rawat_inap' => 'Rawat inap'] as $nilai => $label)
                    <option value="{{ $nilai }}" @selected($v('tujuan_perawatan') === $nilai)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        @if($isBpjs)
            <input type="hidden" name="rujukan[jenis]" :value="f.jenis">
            <div class="grid grid-cols-2 gap-2">
                <label class="cursor-pointer rounded-xl py-2 text-center text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400"><input type="radio" value="spesialis" x-model="f.jenis" @change="resetPpk()" class="sr-only">Spesialis / Sub-spesialis</label>
                <label class="cursor-pointer rounded-xl py-2 text-center text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400"><input type="radio" value="khusus" x-model="f.jenis" @change="resetPpk()" class="sr-only">Rujukan Khusus</label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <template x-if="f.jenis === 'spesialis'">
                    <div class="contents">
                        <div>
                            <label class="label">Spesialis</label>
                            <select class="input" x-model="f.kd_spesialis" @change="pilihSpesialis()">
                                <option value="">— pilih —</option>
                                <template x-for="s in list.spesialis" :key="s.kdSpesialis"><option :value="s.kdSpesialis" x-text="s.nmSpesialis" :selected="s.kdSpesialis === f.kd_spesialis"></option></template>
                            </select>
                        </div>
                        <div>
                            <label class="label">Sub-spesialis <span class="text-rose-500">*</span></label>
                            <select class="input" x-model="f.kd_subspesialis" @change="f.nm_subspesialis = nama(list.sub, 'kdSubSpesialis', 'nmSubSpesialis', f.kd_subspesialis); resetPpk()" :disabled="!list.sub.length">
                                <option value="">— pilih —</option>
                                <template x-for="s in list.sub" :key="s.kdSubSpesialis"><option :value="s.kdSubSpesialis" x-text="s.nmSubSpesialis" :selected="s.kdSubSpesialis === f.kd_subspesialis"></option></template>
                            </select>
                        </div>
                        <div>
                            <label class="label">Sarana</label>
                            <select class="input" x-model="f.kd_sarana" @change="f.nm_sarana = nama(list.sarana, 'kdSarana', 'nmSarana', f.kd_sarana); resetPpk()">
                                <option value="">— tidak ada —</option>
                                <template x-for="s in list.sarana" :key="s.kdSarana"><option :value="s.kdSarana" x-text="s.nmSarana" :selected="s.kdSarana === f.kd_sarana"></option></template>
                            </select>
                        </div>
                    </div>
                </template>
                <template x-if="f.jenis === 'khusus'">
                    <div class="contents">
                        <div>
                            <label class="label">Jenis khusus <span class="text-rose-500">*</span></label>
                            <select class="input" x-model="f.kd_khusus" @change="f.nm_khusus = nama(list.khusus, 'kdKhusus', 'nmKhusus', f.kd_khusus); resetPpk()">
                                <option value="">— pilih —</option>
                                <template x-for="s in list.khusus" :key="s.kdKhusus"><option :value="s.kdKhusus" x-text="s.nmKhusus" :selected="s.kdKhusus === f.kd_khusus"></option></template>
                            </select>
                        </div>
                        <div x-show="['THA','HEM'].includes(f.kd_khusus)">
                            <label class="label">Sub-spesialis (Thalasemia/Hemofili)</label>
                            <input class="input" x-model="f.kd_subspesialis" placeholder="Kode sub-spesialis">
                        </div>
                    </div>
                </template>
                <div>
                    <label class="label">Tanggal rencana rujuk <span class="text-rose-500">*</span></label>
                    <input type="date" name="rujukan[tgl_est_rujuk]" x-model="f.tgl" @change="resetPpk()" class="input" min="{{ $kunjungan->tanggal->format('Y-m-d') }}" max="{{ $kunjungan->tanggal->copy()->addDays(Rujukan::MASA_BERLAKU_HARI)->format('Y-m-d') }}">
                    <p class="hint">Berlaku {{ Rujukan::MASA_BERLAKU_HARI }} hari.</p>
                </div>
            </div>
            @foreach(['kd_spesialis', 'nm_spesialis', 'kd_subspesialis', 'nm_subspesialis', 'kd_sarana', 'nm_sarana', 'kd_khusus', 'nm_khusus', 'kd_ppk', 'nm_ppk', 'alamat_ppk', 'telp_ppk'] as $h)
                <input type="hidden" name="rujukan[{{ $h }}]" :value="f.{{ $h }}">
            @endforeach

            {{-- Faskes tujuan --}}
            <div>
                <div class="mb-2 flex items-center justify-between gap-2">
                    <span class="label mb-0">Faskes tujuan <span class="text-rose-500">*</span></span>
                    <button type="button" @click="cariFaskes()" class="btn btn-secondary btn-sm" :disabled="loading"><x-icon name="search" class="size-4" /><span x-text="loading ? 'Mencari…' : 'Cari faskes rujukan'"></span></button>
                </div>
                <p x-show="err" x-text="err" class="error mb-2"></p>
                <template x-if="f.kd_ppk">
                    <div class="flex items-start gap-3 rounded-xl bg-brand-50 p-3 ring-1 ring-brand-200">
                        <x-icon name="building" class="mt-0.5 size-5 text-brand-700" />
                        <div class="min-w-0 flex-1 text-sm"><div class="font-bold text-slate-800" x-text="f.nm_ppk"></div><div class="text-xs text-slate-500" x-text="[f.kd_ppk, f.alamat_ppk, f.telp_ppk].filter(Boolean).join(' · ')"></div></div>
                        <button type="button" @click="resetPpk()" class="text-slate-400 hover:text-rose-600"><x-icon name="x" class="size-4" /></button>
                    </div>
                </template>
                <div x-show="faskes.length && !f.kd_ppk" class="divide-y divide-slate-100 overflow-hidden rounded-xl ring-1 ring-slate-200">
                    <template x-for="p in faskes" :key="p.kdppk">
                        <button type="button" @click="pilihPpk(p)" class="flex w-full items-center gap-3 px-3 py-2.5 text-left hover:bg-brand-50">
                            <div class="min-w-0 flex-1"><div class="text-sm font-semibold" x-text="p.nmppk"></div><div class="truncate text-xs text-slate-500" x-text="p.alamatPpk + ' · ' + (p.jadwal || '')"></div></div>
                            <div class="w-32 text-right text-xs">
                                <div class="font-semibold" :class="p.persentase >= 80 ? 'text-rose-600' : 'text-slate-700'" x-text="p.jmlRujuk + '/' + p.kapasitas + ' (' + p.persentase + '%)'"></div>
                                <div class="text-slate-400" x-text="(p.distance / 1000).toFixed(1) + ' km'"></div>
                            </div>
                        </button>
                    </template>
                </div>
            </div>

            {{-- TACC --}}
            <div class="grid gap-4 rounded-xl bg-slate-50 p-3 sm:grid-cols-2">
                <div>
                    <label class="label">Kriteria TACC</label>
                    <select name="rujukan[kd_tacc]" x-model="f.kd_tacc" @change="f.alasan_tacc = ''" class="input">
                        @foreach(Rujukan::TACC as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                    <p class="hint">Wajib bila diagnosa termasuk kompetensi FKTP (non-spesialistik).</p>
                </div>
                <div x-show="f.kd_tacc > 0">
                    <label class="label">Alasan TACC</label>
                    <template x-if="opts.alasanTacc[f.kd_tacc]">
                        <select name="rujukan[alasan_tacc]" x-model="f.alasan_tacc" class="input"><option value="">— pilih —</option><template x-for="a in opts.alasanTacc[f.kd_tacc]"><option :value="a" x-text="a" :selected="a === f.alasan_tacc"></option></template></select>
                    </template>
                    <template x-if="!opts.alasanTacc[f.kd_tacc]">
                        <input name="rujukan[alasan_tacc]" x-model="f.alasan_tacc" class="input" :placeholder="f.kd_tacc == 3 ? 'Kode + nama komplikasi (ICD-10)' : 'Penyakit penyerta'">
                    </template>
                </div>
            </div>
        @else
            <p class="rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-500">Pasien non-BPJS — surat rujukan dicetak dan dibawa pasien ke rumah sakit tujuan.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="rujukan[nm_spesialis]" label="Poli / spesialis tujuan" :value="$r?->nm_spesialis" placeholder="mis. Poli Penyakit Dalam" />
                <x-field name="rujukan[tgl_est_rujuk]" label="Tanggal rujuk" type="date" :value="$r?->tgl_est_rujuk?->format('Y-m-d') ?? $kunjungan->tanggal->format('Y-m-d')" />
                <x-field name="rujukan[nm_ppk]" label="Rumah sakit tujuan" :value="$r?->nm_ppk" class="sm:col-span-2" />
                <x-field name="rujukan[alamat_ppk]" label="Alamat" :value="$r?->alamat_ppk" />
                <x-field name="rujukan[telp_ppk]" label="Telepon" :value="$r?->telp_ppk" />
            </div>
        @endif
        <x-field name="rujukan[catatan]" label="Catatan untuk dokter tujuan" type="textarea" rows="2" :value="$v('catatan')" placeholder="mis. Mohon evaluasi dan tatalaksana lebih lanjut" />
        @if($r)
            <a href="{{ route('rujukan.cetak', $r) }}" target="_blank" class="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline"><x-icon name="printer" class="size-4" /> Cetak surat rujukan</a>
        @endif
    </div>
</div>
