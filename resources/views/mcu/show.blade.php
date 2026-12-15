@php
    $pasien = $k->pasien;
    $kunci = $m->tervalidasi();
    $imt = $m->imt();
    $pg = $m->progresPenunjang();
    $f = fn ($kunci2) => old('fisik.'.$kunci2, $m->fisik[$kunci2] ?? null);
@endphp
<x-layouts.app :title="'MCU — '.$pasien->nama">
    <a href="{{ route('mcu.index', ['tanggal' => $k->tanggal->toDateString()]) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Medical Check-up</a>

    <div class="card mb-6 flex flex-wrap items-center gap-4 p-5">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-extrabold text-slate-800">{{ $pasien->nama }}</h1>
                @if($m->kategori)<x-badge :color="$m->kategoriWarna()">{{ $m->kategoriLabel() }}</x-badge>@endif
            </div>
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                <span>RM <b class="font-mono text-slate-700">{{ $pasien->no_rm }}</b></span><span>{{ $pasien->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ $pasien->umur }}</span>
                <span>{{ $m->paket->nama }}</span><span>{{ \App\Models\McuPemeriksaan::KEPERLUAN[$m->keperluan] ?? '' }}</span>
                @if($m->instansi)<span>{{ $m->instansi }}@if($m->jabatan) · {{ $m->jabatan }}@endif</span>@endif
                <span>{{ $k->penjamin->nama }}</span>
            </div>
            @if($pasien->alergi_lengkap)<div class="mt-1 text-xs font-semibold text-rose-700">⚠ Alergi: {{ $pasien->alergi_lengkap }}</div>@endif
        </div>
        <div class="flex flex-wrap gap-2">
            @if(! $k->pembayaran && in_array($k->status, ['menunggu', 'dipanggil', 'diperiksa'], true))
                <form method="POST" action="{{ route('mcu.tagih', $m) }}">@csrf<button class="btn btn-secondary"><x-icon name="wallet" class="size-4" /> Bayar di muka</button></form>
            @endif
            @if($kunci)<a href="{{ route('mcu.cetak', $m) }}" target="_blank" class="btn btn-primary"><x-icon name="printer" class="size-4" /> Surat hasil MCU</a>@endif
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ route('mcu.simpan', $m) }}" class="space-y-6 xl:col-span-2">
            @csrf @method('PUT')
            <fieldset @disabled($kunci) class="space-y-6">
                <div class="card">
                    <div class="card-head"><div class="card-title">Anamnesis</div></div>
                    <div class="card-body grid gap-4 sm:grid-cols-2">
                        @foreach(\App\Models\McuPemeriksaan::ANAMNESIS as $kode => $label)
                            <x-field :name="'anamnesis['.$kode.']'" :label="$label" :value="old('anamnesis.'.$kode, $m->anamnesis[$kode] ?? null)"
                                     :type="in_array($kode, ['riwayat_penyakit', 'paparan_kerja'], true) ? 'textarea' : 'text'" rows="2"
                                     :class="in_array($kode, ['riwayat_penyakit', 'paparan_kerja'], true) ? 'sm:col-span-2' : ''" />
                        @endforeach
                    </div>
                </div>

                @php
                    $nilaiAnam = old('anamnesis', $m->anamnesis ?? []);
                    $awalKerja = collect(['pendidikan', 'status_bekerja', 'satuan_kerja', 'lama_bekerja'])->mapWithKeys(fn ($k) => [$k => $nilaiAnam[$k] ?? null])->all();
                    foreach (config('satusehat_mcu.pajanan') as $g => $c) {
                        $awalKerja["pajanan_$g"] = $nilaiAnam["pajanan_$g"] ?? null;
                        $awalKerja["pajanan_{$g}_opsi"] = array_values((array) ($nilaiAnam["pajanan_{$g}_opsi"] ?? []));
                        $awalKerja["pajanan_{$g}_ket"] = $nilaiAnam["pajanan_{$g}_ket"] ?? null;
                    }
                    $tombolPilih = 'rounded-lg px-3 py-1.5 text-sm ring-1';
                @endphp
                <div class="card" x-data="{
                        v: @js((object) $awalKerja),
                        set(k, x) { this.v[k] = this.v[k] === x ? null : x },
                        toggle(k, x) { const cur = [...(this.v[k] ?? [])]; const i = cur.indexOf(x); i < 0 ? cur.push(x) : cur.splice(i, 1); this.v[k] = cur },
                     }">
                    <div class="card-head">
                        <div>
                            <div class="card-title">Data pekerjaan dan pajanan</div>
                            <div class="text-xs text-slate-500">Standar SATUSEHAT — klik jawaban.</div>
                        </div>
                    </div>
                    <div class="divide-y divide-slate-100">
                        <section class="space-y-3 p-5">
                            <div class="text-sm font-bold text-slate-800">1. Pendidikan dan pekerjaan</div>

                            <div class="grid gap-2 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-start">
                                <div class="pt-1.5 text-sm text-slate-600">Pendidikan terakhir</div>
                                <div class="min-w-0">
                                    <input type="hidden" name="anamnesis[pendidikan]" :value="v.pendidikan ?? ''">
                                    <div class="relative" x-data="{ buka: false, nama: @js(array_map(fn ($i) => $i[0], config('satusehat_mcu.pendidikan'))) }" @click.outside="buka = false" @keydown.escape="buka = false">
                                        <button type="button" @click="buka = !buka" class="input flex w-full items-center justify-between gap-2 py-1.5 text-left">
                                            <span class="truncate" :class="v.pendidikan ? '' : 'text-slate-400'" x-text="v.pendidikan ? nama[v.pendidikan] : 'Pilih pendidikan terakhir…'"></span>
                                            <x-icon name="chevron-down" class="size-4 shrink-0 text-slate-400" />
                                        </button>
                                        <div x-show="buka" x-cloak class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
                                            @foreach(config('satusehat_mcu.pendidikan') as $o => $info)
                                                <button type="button" @click="set('pendidikan', @js($o)); buka = false" class="flex w-full items-center justify-between gap-2 px-3 py-1.5 text-left text-sm hover:bg-slate-50"
                                                        :class="v.pendidikan === @js($o) ? 'font-semibold text-brand-700' : ''">
                                                    <span>{{ $info[0] }}</span>
                                                    <span x-show="v.pendidikan === @js($o)" x-cloak><x-icon name="check" class="size-4" /></span>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="grid gap-2 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-start">
                                <div class="pt-1.5 text-sm text-slate-600">Status bekerja</div>
                                <div>
                                    <input type="hidden" name="anamnesis[status_bekerja]" :value="v.status_bekerja ?? ''">
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach(['bekerja' => 'Bekerja', 'tidak' => 'Tidak bekerja'] as $o => $l)
                                            <button type="button" @click="set('status_bekerja', @js($o))"
                                                    :class="v.status_bekerja === @js($o) ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-slate-600 ring-slate-200 hover:ring-brand-300'"
                                                    class="{{ $tombolPilih }}">{{ $l }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            <div x-show="v.status_bekerja === 'bekerja'" x-cloak class="space-y-3">
                                <div class="grid gap-2 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-start">
                                    <div class="pt-1.5 text-sm text-slate-600">Nama institusi / perusahaan</div>
                                    <div class="pt-1.5 text-sm text-slate-800">{{ $m->instansi ?: '—' }} <span class="text-xs text-slate-400">(diisi saat pendaftaran MCU)</span></div>
                                </div>
                                <div class="grid gap-2 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-start">
                                    <div class="pt-1.5 text-sm text-slate-600">Satuan kerja / departemen / divisi</div>
                                    <input type="text" name="anamnesis[satuan_kerja]" x-model="v.satuan_kerja" maxlength="150" class="input" placeholder="Contoh: Bagian Produksi">
                                </div>
                                <div class="grid gap-2 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-start">
                                    <div class="pt-1.5 text-sm text-slate-600">Lama bekerja</div>
                                    <div>
                                        <input type="hidden" name="anamnesis[lama_bekerja]" :value="v.lama_bekerja ?? ''">
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach(config('satusehat_mcu.lama_bekerja') as $o => $info)
                                                <button type="button" @click="set('lama_bekerja', @js($o))"
                                                        :class="v.lama_bekerja === @js($o) ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-slate-600 ring-slate-200 hover:ring-brand-300'"
                                                        class="{{ $tombolPilih }}">{{ $info[0] }}</button>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="space-y-3 p-5">
                            <div class="text-sm font-bold text-slate-800">2. Riwayat pajanan di tempat kerja</div>
                            @foreach(config('satusehat_mcu.pajanan') as $g => $c)
                                <div class="grid gap-2 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-start">
                                    <div class="pt-1.5 text-sm text-slate-600">Pajanan {{ strtolower($c['label']) }}</div>
                                    <div class="min-w-0 space-y-2">
                                        <input type="hidden" name="anamnesis[pajanan_{{ $g }}]" :value="v.pajanan_{{ $g }} ?? ''">
                                        <div class="inline-flex rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                                            @foreach(['tidak' => 'Tidak', 'ya' => 'Ya'] as $o => $l)
                                                <button type="button" @click="set('pajanan_{{ $g }}', '{{ $o }}')"
                                                        :class="v.pajanan_{{ $g }} === '{{ $o }}' ? '{{ $o === 'ya' ? 'bg-amber-500 text-white' : 'bg-white text-slate-800 shadow-sm' }}' : 'text-slate-500'"
                                                        class="rounded-lg px-4 py-1.5">{{ $l }}</button>
                                            @endforeach
                                        </div>
                                        <div x-show="v.pajanan_{{ $g }} === 'ya'" x-cloak class="space-y-2">
                                            <template x-for="o in (v.pajanan_{{ $g }}_opsi ?? [])"><input type="hidden" name="anamnesis[pajanan_{{ $g }}_opsi][]" :value="o"></template>
                                            <div class="relative" x-data="{ buka: false, nama: @js(array_map(fn ($i) => $i[0], $c['opsi'])) }" @click.outside="buka = false" @keydown.escape="buka = false">
                                                <button type="button" @click="buka = !buka" class="input flex w-full items-center justify-between gap-2 py-1.5 text-left">
                                                    <span class="truncate" :class="(v.pajanan_{{ $g }}_opsi ?? []).length ? '' : 'text-slate-400'"
                                                          x-text="(v.pajanan_{{ $g }}_opsi ?? []).length ? (v.pajanan_{{ $g }}_opsi ?? []).map(o => nama[o]).join(', ') : 'Pilih pajanan…'"></span>
                                                    <span class="flex shrink-0 items-center gap-2">
                                                        <span x-show="(v.pajanan_{{ $g }}_opsi ?? []).length" x-cloak class="rounded-md bg-brand-50 px-1.5 text-xs font-bold text-brand-700" x-text="(v.pajanan_{{ $g }}_opsi ?? []).length"></span>
                                                        <x-icon name="chevron-down" class="size-4 text-slate-400" />
                                                    </span>
                                                </button>
                                                <div x-show="buka" x-cloak class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
                                                    @foreach($c['opsi'] as $o => $info)
                                                        <button type="button" @click="toggle('pajanan_{{ $g }}_opsi', @js($o))" class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm hover:bg-slate-50">
                                                            <span class="grid size-4 shrink-0 place-items-center rounded border"
                                                                  :class="(v.pajanan_{{ $g }}_opsi ?? []).includes(@js($o)) ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-300 bg-white text-transparent'">
                                                                <x-icon name="check" class="size-3" />
                                                            </span>
                                                            <span>{{ $info[0] }}</span>
                                                        </button>
                                                    @endforeach
                                                </div>
                                            </div>
                                            <input type="text" x-show="(v.pajanan_{{ $g }}_opsi ?? []).includes('lain')" x-cloak name="anamnesis[pajanan_{{ $g }}_ket]" x-model="v.pajanan_{{ $g }}_ket"
                                                   maxlength="255" class="input" placeholder="Sebutkan pajanan lain…">
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </section>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head"><div class="card-title">Pemeriksaan fisik</div>
                        @if($imt)<span class="text-sm font-semibold text-slate-600">IMT {{ $imt['nilai'] }} · {{ $imt['kategori'] }}</span>@endif</div>
                    <div class="card-body grid gap-4 sm:grid-cols-3">
                        @foreach(\App\Models\McuPemeriksaan::FISIK as $kode => [$label, $petunjuk])
                            @if($kode === 'buta_warna')
                                <x-field :name="'fisik['.$kode.']'" :label="$label" type="select" :options="['' => '—'] + \App\Models\McuPemeriksaan::BUTA_WARNA" :value="$f($kode)" />
                            @elseif($kode === 'gigi')
                                <div class="sm:col-span-3">
                                    <span class="label">Gigi &amp; mulut</span>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach(config('satusehat_mcu.gigi') as $pil => $c)
                                            <label class="cursor-pointer rounded-xl px-3 py-1.5 text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-300">
                                                <input type="checkbox" name="fisik[gigi_kondisi][]" value="{{ $pil }}" class="sr-only" @checked(in_array($pil, (array) old('fisik.gigi_kondisi', $m->fisik['gigi_kondisi'] ?? []), true))>{{ $c[0] }}</label>
                                        @endforeach
                                    </div>
                                    <x-field name="fisik[gigi]" label="Keterangan gigi & mulut" :value="$f('gigi')" placeholder="Temuan lain (opsional)" class="mt-2" />
                                </div>
                            @elseif($kode === 'pendengaran')
                                <x-field name="fisik[pendengaran_kanan]" label="Pendengaran telinga kanan" type="select" :options="['' => '—'] + array_map(fn ($c) => $c[0], config('satusehat_mcu.pendengaran'))" :value="$f('pendengaran_kanan')" />
                                <x-field name="fisik[pendengaran_kiri]" label="Pendengaran telinga kiri" type="select" :options="['' => '—'] + array_map(fn ($c) => $c[0], config('satusehat_mcu.pendengaran'))" :value="$f('pendengaran_kiri')" />
                                <x-field name="fisik[pendengaran]" label="Keterangan pendengaran" :value="$f('pendengaran')" placeholder="Temuan lain (opsional)" />
                            @else
                                <x-field :name="'fisik['.$kode.']'" :label="$label" :value="$f($kode)" :placeholder="$petunjuk ?: 'Normal / temuan'"
                                         :required="in_array($kode, ['tinggi', 'berat', 'td'], true)" />
                            @endif
                        @endforeach
                        <x-field name="jabatan" label="Jabatan / bagian" :value="$m->jabatan" />
                    </div>
                    @unless($kunci)<div class="flex justify-end border-t border-slate-100 p-4"><button class="btn btn-primary">Simpan pemeriksaan fisik</button></div>@endunless
                    @if($m->pemeriksa)<p class="px-5 pb-4 text-xs text-slate-500">Diperiksa oleh {{ $m->pemeriksa->name }} · {{ $m->updated_at->format('d/m H:i') }}</p>@endif
                </div>
            </fieldset>
        </form>

        <div class="space-y-6">
            <div class="card">
                <div class="card-head"><div class="card-title">Hasil penunjang</div><span @class(['text-sm font-semibold', 'text-emerald-600' => $pg['selesai'] === $pg['total'], 'text-amber-600' => $pg['selesai'] < $pg['total']])>{{ $pg['selesai'] }}/{{ $pg['total'] }} selesai</span></div>
                <div class="card-body">
                    @include('mcu._hasil', ['orders' => $orders])
                    @if($orders->isEmpty())<p class="text-sm text-slate-400">Paket tanpa pemeriksaan penunjang.</p>@endif
                </div>
            </div>

            @if($kunci)
                <div class="card"><div class="card-body space-y-2 text-sm">
                    <div class="flex items-center gap-2"><span class="text-slate-500">Kesimpulan:</span><x-badge :color="$m->kategoriWarna()">{{ $m->kategoriLabel() }}</x-badge></div>
                    @if($m->temuan)<div><span class="text-slate-500">Temuan:</span><div class="whitespace-pre-line">{{ $m->temuan }}</div></div>@endif
                    @if($m->saran)<div><span class="text-slate-500">Saran:</span><div class="whitespace-pre-line">{{ $m->saran }}</div></div>@endif
                    <p class="text-xs text-slate-500">Divalidasi {{ $m->validator?->name }} · {{ $m->divalidasi_at->format('d/m/Y H:i') }}</p>
                </div></div>
            @elseif(auth()->user()->hasRole('dokter'))
                <form method="POST" action="{{ route('mcu.validasi', $m) }}" class="card" x-data="{ kat: @js(old('kategori', 'fit')) }">
                    @csrf
                    <div class="card-head"><div class="card-title">Kesimpulan dokter</div></div>
                    <div class="card-body space-y-3">
                        <div class="grid grid-cols-2 gap-2">
                            @foreach(\App\Models\McuPemeriksaan::KATEGORI as $v => [$l, $w])
                                <label class="cursor-pointer rounded-xl px-2 py-2 text-center text-xs font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400">
                                    <input type="radio" name="kategori" value="{{ $v }}" x-model="kat" class="sr-only">{{ $l }}</label>
                            @endforeach
                        </div>
                        @error('kategori')<p class="error">{{ $message }}</p>@enderror
                        <x-field name="temuan" label="Temuan" type="textarea" rows="3" placeholder="mis. Hipertensi grade 1, kolesterol 245 mg/dL, IMT 27,1" />
                        <x-field name="saran" label="Saran" type="textarea" rows="3" placeholder="mis. Diet rendah garam & lemak, olahraga 150 menit/minggu, kontrol TD 1 bulan" />
                        <button class="btn btn-primary w-full" @disabled($pg['selesai'] < $pg['total'])>Validasi & kunci</button>
                        @if($pg['selesai'] < $pg['total'])<p class="hint">Menunggu seluruh hasil lab/radiologi divalidasi.</p>@endif
                    </div>
                </form>
            @else
                <div class="card"><div class="card-body text-sm text-slate-500">Kesimpulan & validasi dilakukan oleh dokter setelah fisik dan hasil penunjang lengkap.</div></div>
            @endif
        </div>
    </div>
</x-layouts.app>
