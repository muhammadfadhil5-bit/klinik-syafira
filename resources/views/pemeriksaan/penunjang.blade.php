{{-- Order laboratorium & radiologi dari dokter. Item yang sudah diproses tidak bisa diubah dari sini. --}}
@foreach($penunjang as $jenis => $pj)
    @php
        $draf = $pj['orders']->firstWhere('status', 'diminta');
        $berjalan = $pj['orders']->whereIn('status', ['diproses', 'selesai']);
        $terkunciIds = $berjalan->flatMap->items->pluck('tindakan_id')->all();
        $dipilih = collect(old("penunjang.$jenis.items", $draf?->items->pluck('tindakan_id')->all() ?? []))->map(fn ($v) => (int) $v)->all();
        $katalog = $pj['katalog']->map(fn ($t) => ['id' => $t->id, 'kode' => $t->kode, 'nama' => $t->nama, 'harga' => (float) $pj['harga'][$t->id], 'kunci' => in_array($t->id, $terkunciIds, true)])->values();
        $judul = \App\Models\OrderPenunjang::JENIS[$jenis];
    @endphp
    <div class="card" x-data="{ q: '', pilih: @js($dipilih), katalog: @js($katalog),
            get tampil() { const s = this.q.toLowerCase(); return this.katalog.filter(t => !t.kunci && (!s || t.nama.toLowerCase().includes(s) || t.kode.toLowerCase().includes(s))) },
            get total() { return this.katalog.filter(t => this.pilih.includes(t.id)).reduce((s, t) => s + t.harga, 0) } }">
        <input type="hidden" name="penunjang[{{ $jenis }}][items]" value="">
        <div class="card-head"><div class="card-title">Order {{ $judul }}</div><span class="text-sm font-bold text-slate-700" x-text="rupiah(total)"></span></div>
        <div class="card-body space-y-4">
            @foreach($berjalan as $o)
                @php [$sl, $sc] = \App\Models\OrderPenunjang::STATUS[$o->status]; @endphp
                <div class="rounded-xl bg-slate-50 px-3 py-2 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span><span class="font-mono text-xs">{{ $o->no_order }}</span> · {{ $o->items->map(fn ($i) => $i->tindakan->nama)->implode(', ') }}</span>
                        <span class="flex items-center gap-2"><x-badge :color="$sc">{{ $sl }}</x-badge>
                            @if($o->status === 'selesai')<a href="{{ route('penunjang.cetak', [$jenis, $o]) }}" target="_blank" class="text-xs font-semibold text-brand-600">Lihat hasil</a>@endif</span>
                    </div>
                    @if($o->status === 'selesai' && $jenis === 'lab')
                        <div class="mt-1 flex flex-wrap gap-x-3 text-xs">
                            @foreach($o->items as $i)
                                @foreach($i->hasil['parameter'] ?? [] as $par)<span @class(['font-bold text-rose-700' => $par['flag']])>{{ $par['nama'] }} {{ $par['nilai'] }} {{ $par['satuan'] }}{{ $par['flag'] ? ' ('.$par['flag'].')' : '' }}</span>@endforeach
                                @if(isset($i->hasil['nilai']))<span>{{ $i->tindakan->nama }}: {{ $i->hasil['nilai'] }}</span>@endif
                            @endforeach
                        </div>
                    @elseif($o->status === 'selesai')
                        @foreach($o->items as $i)@if(filled($i->hasil['kesan'] ?? null))<div class="mt-1 text-xs"><b>{{ $i->tindakan->nama }}:</b> {{ $i->hasil['kesan'] }}</div>@endif @endforeach
                    @endif
                </div>
            @endforeach

            @if($pj['katalog']->isEmpty())
                <p class="text-sm text-slate-400">Belum ada daftar pemeriksaan {{ strtolower($judul) }}. Admin dapat menambahkannya di Master → Tindakan & Tarif (jenis penunjang: {{ $judul }}).</p>
            @else
                <input x-model="q" class="input" placeholder="Cari pemeriksaan {{ strtolower($judul) }}…">
                <div class="grid max-h-72 gap-1.5 overflow-y-auto sm:grid-cols-2">
                    <template x-for="t in tampil" :key="t.id">
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-checked:border-brand-300 has-checked:bg-brand-50/60">
                            <input type="checkbox" name="penunjang[{{ $jenis }}][items][]" :value="t.id" x-model.number="pilih" class="size-4 rounded border-slate-300 text-brand-600">
                            <span class="flex-1" x-text="t.nama"></span><span class="text-xs text-slate-500" x-text="rupiah(t.harga)"></span>
                        </label>
                    </template>
                </div>
                {{-- Item terpilih yang tidak tampil karena filter pencarian tetap terkirim --}}
                <template x-for="id in pilih.filter(id => !tampil.find(t => t.id === id))" :key="'h'+id"><input type="hidden" name="penunjang[{{ $jenis }}][items][]" :value="id"></template>
                <div class="grid gap-3 sm:grid-cols-4">
                    <label class="flex items-center gap-2 text-sm font-semibold text-rose-700"><input type="hidden" name="penunjang[{{ $jenis }}][cito]" value="0"><input type="checkbox" name="penunjang[{{ $jenis }}][cito]" value="1" @checked(old("penunjang.$jenis.cito", $draf?->cito)) class="size-4 rounded border-slate-300 text-rose-600"> CITO</label>
                    <input name="penunjang[{{ $jenis }}][catatan]" value="{{ old("penunjang.$jenis.catatan", $draf?->catatan_klinis) }}" class="input sm:col-span-3" placeholder="Keterangan klinis untuk petugas {{ strtolower($judul) }}">
                </div>
                <p class="hint">Order terkirim ke {{ strtolower($judul) }} saat pemeriksaan disimpan. Biaya masuk tagihan kasir sesuai tarif penjamin.</p>
            @endif
        </div>
    </div>
@endforeach
<input type="hidden" name="penunjang_form" value="1">
