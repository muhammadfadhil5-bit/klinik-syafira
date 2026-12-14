{{--
    Asesmen awal rawat jalan terstruktur (akreditasi). Dokter/perawat cukup klik: Ya/Tidak, pilihan, atau ketik dengan saran otomatis.
    Item bertanda * wajib lengkap sebelum pemeriksaan diselesaikan (setelan outlet "asesmen_wajib").
--}}
@php
    use App\Models\Asesmen;
    $katalog = Asesmen::katalog();
    $awal = old('asesmen_awal') ? Asesmen::bersihkan((array) old('asesmen_awal')) : ($asesmen?->data ?? []);
    // Isi otomatis dari data pasien bila asesmen belum pernah diisi
    if (! $asesmen && ! old('asesmen_awal')) {
        if ($p->alergi_lengkap) { $awal['riwayat']['alergi'] = 'ya'; $awal['riwayat']['alergi_ket'] = $p->alergi_lengkap; }
        if ($p->riwayat_penyakit) { $awal['riwayat']['rpd'] = 'ya'; $awal['riwayat']['rpd_ket'] = $p->riwayat_penyakit; }
        if ($p->riwayat_keluarga) { $awal['riwayat']['rpk'] = 'ya'; $awal['riwayat']['rpk_ket'] = $p->riwayat_keluarga; }
        if ($p->pekerjaan) { $awal['psikososial']['pekerjaan'] = $p->pekerjaan; }
        if ($kunjungan->keluhan) { $awal['riwayat']['rps'] = $kunjungan->keluhan; }
    }
    // Nama pilihan berkode sudah tampil sebagai daftar, jadi tidak diulang di kotak ketik
    foreach ($awal['kode'] ?? [] as $item => $baris) {
        $awal['riwayat'][$item.'_ket'] = implode('; ', array_diff(array_filter(array_map('trim', explode(';', $awal['riwayat'][$item.'_ket'] ?? ''))), array_column($baris, 'label')));
    }
    $wajib = collect($katalog)->flatMap(fn ($d, $b) => collect($d['item'])->filter(fn ($i) => $i['wajib'] ?? false)->keys()->map(fn ($k) => "$b.$k"))->values();
@endphp
<div class="card" x-data="{
        a: @js((object) $awal),
        wajib: @js($wajib),
        nilai(b, k) { return (this.a[b] ?? {})[k] },
        set(b, k, v) { this.a[b] = { ...(this.a[b] ?? {}), [k]: v } },
        toggle(b, k, v) { const cur = [...(this.nilai(b, k) ?? [])]; const i = cur.indexOf(v); i < 0 ? cur.push(v) : cur.splice(i, 1); this.set(b, k, cur) },
        semuaNormal() { @foreach($katalog['fisik']['item'] as $k => $i) @if(($i['opsi'] ?? null) === ['Normal', 'Tidak normal']) this.set('fisik', '{{ $k }}', 'Normal'); @endif @endforeach },
        get lengkap() { const n = this.wajib.filter(w => { const [b, k] = w.split('.'); const v = this.nilai(b, k); return Array.isArray(v) ? v.length : (v ?? '') !== '' }).length; return Math.round(n / this.wajib.length * 100) },
     }">
    <input type="hidden" name="asesmen_form" value="1">
    <div class="card-head">
        <div>
            <div class="card-title">Asesmen awal rawat jalan</div>
            <div class="text-xs text-slate-500">Standar akreditasi — klik jawaban; item <span class="text-rose-500">*</span> wajib.</div>
        </div>
        <div class="flex items-center gap-2">
            <div class="h-2 w-24 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full transition-all" :class="lengkap === 100 ? 'bg-emerald-500' : 'bg-amber-400'" :style="'width:' + lengkap + '%'"></div></div>
            <span class="text-xs font-bold" :class="lengkap === 100 ? 'text-emerald-700' : 'text-amber-700'" x-text="lengkap + '%'"></span>
        </div>
    </div>
    @error('asesmen_awal')<p class="mx-5 mt-4 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 ring-1 ring-rose-200">{{ $message }}</p>@enderror

    <div class="divide-y divide-slate-100">
        @foreach($katalog as $b => $bagian)
            <section class="p-5" x-data="{ buka: true }">
                <button type="button" @click="buka = !buka" class="flex w-full items-center justify-between text-left">
                    <span class="text-sm font-bold text-slate-800">{{ $loop->iteration }}. {{ $bagian['judul'] }}</span>
                    <span class="flex items-center gap-2">
                        @if($b === 'fisik')<span @click.stop="semuaNormal()" class="cursor-pointer rounded-lg bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100">Semua normal</span>@endif
                        @if($b === 'gizi')<span class="rounded-lg bg-slate-100 px-2 py-1 text-xs font-semibold" x-text="'Skor MST: ' + (({{ json_encode($bagian['item']['bb_turun']['opsi']) }})[nilai('gizi','bb_turun')] ?? 0) + (({{ json_encode($bagian['item']['nafsu_makan']['opsi']) }})[nilai('gizi','nafsu_makan')] ?? 0)"></span>@endif
                        <span class="transition" :class="buka || 'rotate-180'"><x-icon name="chevron-down" class="size-4 text-slate-400" /></span>
                    </span>
                </button>
                <div x-show="buka" class="mt-3 space-y-3">
                    @foreach($bagian['item'] as $k => $item)
                        @continue(($item['khusus'] ?? null) && $item['khusus'] !== $p->jenis_kelamin)
                        @php
                            $nama = "asesmen_awal[$b][$k]";
                            $opsi = isset($item['opsi']) ? (array_is_list($item['opsi']) ? $item['opsi'] : array_keys($item['opsi'])) : [];
                            $listId = "saran_{$b}_{$k}";
                        @endphp
                        <div class="grid gap-2 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-start">
                            <div class="pt-1.5 text-sm text-slate-600">{{ $item['label'] }}@if($item['wajib'] ?? false)<span class="text-rose-500"> *</span>@endif</div>
                            <div class="space-y-2">
                                @if($item['tipe'] === 'yt')
                                    <input type="hidden" name="{{ $nama }}" :value="nilai('{{ $b }}', '{{ $k }}') ?? ''">
                                    <div class="inline-flex rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                                        @foreach(['tidak' => 'Tidak', 'ya' => 'Ya'] as $v => $l)
                                            <button type="button" @click="set('{{ $b }}', '{{ $k }}', nilai('{{ $b }}', '{{ $k }}') === '{{ $v }}' ? null : '{{ $v }}')"
                                                    :class="nilai('{{ $b }}', '{{ $k }}') === '{{ $v }}' ? '{{ $v === 'ya' ? 'bg-amber-500 text-white' : 'bg-white text-slate-800 shadow-sm' }}' : 'text-slate-500'"
                                                    class="rounded-lg px-4 py-1.5">{{ $l }}</button>
                                        @endforeach
                                    </div>
                                @elseif($item['tipe'] === 'pilih')
                                    <input type="hidden" name="{{ $nama }}" :value="nilai('{{ $b }}', '{{ $k }}') ?? ''">
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($opsi as $o)
                                            <button type="button" @click="set('{{ $b }}', '{{ $k }}', nilai('{{ $b }}', '{{ $k }}') === @js($o) ? null : @js($o))"
                                                    :class="nilai('{{ $b }}', '{{ $k }}') === @js($o) ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-slate-600 ring-slate-200 hover:ring-brand-300'"
                                                    class="rounded-lg px-3 py-1.5 text-sm ring-1">{{ $o }}</button>
                                        @endforeach
                                    </div>
                                @elseif($item['tipe'] === 'multi')
                                    <template x-for="v in (nilai('{{ $b }}', '{{ $k }}') ?? [])"><input type="hidden" name="{{ $nama }}[]" :value="v"></template>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($opsi as $o)
                                            <button type="button" @click="toggle('{{ $b }}', '{{ $k }}', @js($o))"
                                                    :class="(nilai('{{ $b }}', '{{ $k }}') ?? []).includes(@js($o)) ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-slate-600 ring-slate-200 hover:ring-brand-300'"
                                                    class="rounded-lg px-3 py-1.5 text-sm ring-1">{{ $o }}</button>
                                        @endforeach
                                    </div>
                                @else
                                    <input name="{{ $nama }}" list="{{ $listId }}" :value="nilai('{{ $b }}', '{{ $k }}') ?? ''" @input="set('{{ $b }}', '{{ $k }}', $event.target.value)" class="input py-1.5" placeholder="Ketik atau pilih saran…" autocomplete="off">
                                @endif

                                @php $berkode = $b === 'riwayat' && array_key_exists($k, Asesmen::DAFTAR_KODE); @endphp
                                @if(! $berkode && (($item['ket'] ?? false) || ($item['tipe'] === 'teks' && isset($item['saran']))))
                                    @if($item['ket'] ?? false)
                                        <input name="asesmen_awal[{{ $b }}][{{ $k }}_ket]" list="{{ $listId }}" :value="nilai('{{ $b }}', '{{ $k }}_ket') ?? ''" @input="set('{{ $b }}', '{{ $k }}_ket', $event.target.value)"
                                               x-show="{{ $item['tipe'] === 'yt' ? "nilai('$b', '$k') === 'ya'" : "nilai('$b', '$k') === 'Tidak normal'" }}" x-cloak
                                               class="input py-1.5" placeholder="{{ $item['tipe'] === 'yt' ? 'Sebutkan…' : 'Temuan…' }}" autocomplete="off">
                                    @endif
                                    @isset($item['saran'])
                                        <datalist id="{{ $listId }}">@foreach($item['saran'] as $s)<option value="{{ $s }}"></option>@endforeach</datalist>
                                    @endisset
                                @endif

                                {{-- Satu kotak: yang dipilih dari daftar dikirim ke SATUSEHAT, ketikan lain hanya jadi catatan --}}
                                @if($berkode)
                                    <div x-show="nilai('riwayat', '{{ $k }}') === 'ya'" x-cloak class="space-y-1.5" @click.outside="hasil = []"
                                         x-data="{ hasil: [], async cari(teks) {
                                             const q = teks.split(';').pop().trim();
                                             if (q.length < 3 && (q !== '' || '{{ $k }}' === 'obat_rutin')) { this.hasil = []; return; }
                                             const res = await fetch('{{ route('lookup.riwayat') }}?' + new URLSearchParams({ jenis: '{{ $k }}', q }), { headers: { Accept: 'application/json' } });
                                             this.hasil = res.ok ? await res.json() : [];
                                         } }">
                                        <template x-for="(t, n) in (nilai('kode', '{{ $k }}') ?? [])" :key="t.kode">
                                            <div class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-1.5 text-sm ring-1 ring-slate-200">
                                                <input type="hidden" :name="`asesmen_awal[kode][{{ $k }}][${n}][kode]`" :value="t.kode">
                                                <input type="hidden" :name="`asesmen_awal[kode][{{ $k }}][${n}][nama]`" :value="t.nama">
                                                <span class="flex-1"><span class="block" x-text="t.kode + ' · ' + t.nama"></span><span class="block text-xs text-slate-500" x-show="t.label && t.label !== t.nama" x-text="t.label"></span></span>
                                                @if($k === 'rpd')
                                                    <select :name="`asesmen_awal[kode][rpd][${n}][status]`" x-model="t.status" class="input w-44 py-1" aria-label="Status penyakit">
                                                        <option value="active">Masih berlangsung</option>
                                                        <option value="inactive">Sudah berakhir</option>
                                                    </select>
                                                @endif
                                                <button type="button" @click="set('kode', '{{ $k }}', nilai('kode', '{{ $k }}').filter(x => x.kode !== t.kode))" class="text-xs font-semibold text-rose-600">Hapus</button>
                                            </div>
                                        </template>
                                        <input name="asesmen_awal[riwayat][{{ $k }}_ket]" @if($k === 'obat_rutin') list="{{ $listId }}" @endif @focus="cari($event.target.value)" :value="nilai('riwayat', '{{ $k }}_ket') ?? ''" class="input py-1.5" autocomplete="off"
                                               @input="set('riwayat', '{{ $k }}_ket', $event.target.value)" @input.debounce.400ms="cari($event.target.value)" @keydown.enter.prevent
                                               placeholder="{{ $k === 'obat_rutin' ? 'Ketik nama obat, mis. amlodipine' : 'Ketik nama penyakit, mis. asma' }}">
                                        @if($k === 'obat_rutin')<datalist id="{{ $listId }}">@foreach($item['saran'] as $s)<option value="{{ $s }}"></option>@endforeach</datalist>@endif
                                        <div x-show="hasil.length" class="max-h-48 overflow-auto rounded-xl border border-slate-200">
                                            <template x-for="i in hasil" :key="i.kode">
                                                <button type="button" class="block w-full px-3 py-1.5 text-left text-sm hover:bg-slate-50" 
                                                        @click="set('kode', '{{ $k }}', [...(nilai('kode', '{{ $k }}') ?? []).filter(x => x.kode !== i.kode), { ...i, status: 'active' }]);
                                                                set('riwayat', '{{ $k }}_ket', (nilai('riwayat', '{{ $k }}_ket') ?? '').split(';').slice(0, -1).join(';')); hasil = []">
                                                    <span class="block" x-text="i.kode + ' · ' + i.nama"></span><span class="block text-xs text-slate-500" x-show="i.label && i.label !== i.nama" x-text="i.label"></span>
                                                </button>
                                            </template>
                                        </div>
                                        <p x-show="(nilai('riwayat', '{{ $k }}_ket') ?? '').trim()" class="text-xs text-amber-700">Ketikan yang tidak dipilih dari daftar disimpan sebagai catatan, <b>tidak dikirim ke SATUSEHAT</b>.</p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
    @if($asesmen)
        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Terakhir diisi {{ $asesmen->petugas?->name ?? '—' }} · {{ $asesmen->updated_at->translatedFormat('d M Y H:i') }}</div>
    @endif
</div>
