<x-layouts.app title="Resep {{ $resep->no_resep }}">
    @php
        $k = $resep->kunjungan;
        $lunas = (bool) $k->pembayaran;
        $bolehRevisi = $resep->status !== 'diserahkan';
        $u = auth()->user();
        $resepInit = $resep->items->map(fn ($i) => [
            'id' => $i->id,
            'obat_id' => $i->obat_id,
            'nama' => $i->obat->nama,
            'satuan' => $i->obat->satuan,
            'stok' => (int) $i->obat->stok,
            'harga' => (float) $i->obat->harga_jual,
            'qty' => (int) $i->qty,
            'aturan_pakai' => (string) ($i->aturan_pakai ?? ''),
        ])->values()->all();
    @endphp
    <a href="{{ route('farmasi.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Resep masuk</a>

    <div class="grid gap-6 xl:grid-cols-3" x-data="{ edit: {{ $errors->any() ? 'true' : 'false' }} }">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head flex-wrap">
                    <div><div class="card-title">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-500">{{ $resep->no_resep }} · RM {{ $k->pasien->no_rm }} · {{ $k->pasien->umur }}</div></div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if($bolehRevisi)
                            <button type="button" @click="edit = !edit" @class(['btn btn-sm', 'btn-secondary'])>
                                <x-icon name="edit" class="size-4" /> <span x-text="edit ? 'Tutup Revisi' : 'Revisi Resep'"></span>
                            </button>
                        @endif
                        <a href="{{ route('farmasi.etiket', $resep) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="printer" class="size-4" /> Etiket</a>
                    </div>
                </div>
                @if($k->pasien->alergi_lengkap)<div class="mx-5 mt-4 rounded-xl bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700">⚠ Alergi: {{ $k->pasien->alergi_lengkap }}</div>@endif

                <div x-show="!edit">
                    <table class="table mt-2">
                        <thead><tr><th>Obat</th><th class="text-center">Jumlah</th><th>Aturan pakai</th><th class="text-center">Stok</th></tr></thead>
                        <tbody>
                        @forelse($resep->items as $i)
                            <tr>
                                <td class="font-semibold text-slate-800">{{ $i->obat->nama }}</td>
                                <td class="text-center">{{ $i->qty }} {{ $i->obat->satuan }}</td>
                                <td class="italic">{{ $i->aturan_pakai ?: '—' }}</td>
                                <td class="text-center"><span @class(['font-semibold', 'text-rose-600' => $i->obat->stok < $i->qty && $resep->status !== 'diserahkan'])>{{ $i->obat->stok }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><x-empty icon="pill" text="Tidak ada item obat pada resep ini." /></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    @if($resep->catatan)<div class="border-t border-slate-100 px-5 py-3 text-sm"><span class="text-slate-500">Catatan resep:</span> {{ $resep->catatan }}</div>@endif
                </div>

                @if($bolehRevisi && ! $lunas)
                    <form method="POST" action="{{ route('farmasi.revisi', $resep) }}" x-show="edit" @if(! $errors->any()) x-cloak @endif
                          x-data="{ rx: @js($resepInit),
                                    addObat(o) { const ex = this.rx.find(x => x.obat_id === o.id); if (ex) { ex.qty++ } else { this.rx.push({ obat_id: o.id, nama: o.nama, satuan: o.satuan, stok: Number(o.stok), harga: Number(o.harga_jual), qty: 1, aturan_pakai: '3 x 1 sesudah makan' }) } },
                                    get total() { return this.rx.reduce((s, r) => s + (Number(r.harga) || 0) * (Number(r.qty) || 0), 0) } }"
                          class="border-t border-slate-100 p-5 space-y-4"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
                        @csrf @method('PUT')
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-sm font-bold text-slate-800">Revisi item obat (sebelum dibayar di kasir)</div>
                            <div class="text-sm font-bold text-brand-700" x-text="'Estimasi: ' + rupiah(total)"></div>
                        </div>
                        <div x-data="lookup('{{ route('lookup.obat') }}')" class="relative">
                            <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" class="input" placeholder="Cari obat untuk tambah / substitusi…">
                            <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                <template x-for="o in items" :key="o.id">
                                    <button type="button" @click="if (o.stok > 0) { addObat(o); q=''; open=false }" :class="o.stok <= 0 && 'opacity-50 cursor-not-allowed'" class="flex w-full justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50">
                                        <span x-text="o.nama"></span>
                                        <span class="text-xs text-slate-500" x-text="'stok ' + o.stok + ' ' + o.satuan + ' · ' + rupiah(o.harga_jual)"></span>
                                    </button>
                                </template>
                                <div x-show="!items.length" class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan.</div>
                            </div>
                        </div>
                        @error('resep')<p class="error">{{ $message }}</p>@enderror
                        <div class="space-y-2">
                            <template x-for="(r, i) in rx" :key="r.obat_id">
                                <div class="grid grid-cols-12 items-center gap-2 rounded-xl bg-slate-50 px-3 py-2">
                                    <input type="hidden" :name="`resep[${i}][obat_id]`" :value="r.obat_id">
                                    <div class="col-span-12 md:col-span-4">
                                        <div class="text-sm font-semibold text-slate-800" x-text="r.nama"></div>
                                        <div class="text-xs" :class="r.qty > r.stok ? 'font-semibold text-rose-600' : 'text-slate-400'" x-text="'stok ' + r.stok + ' ' + r.satuan + ' · ' + rupiah(r.harga)"></div>
                                    </div>
                                    <input type="number" min="1" max="999" :name="`resep[${i}][qty]`" x-model.number="r.qty" class="input col-span-3 py-1.5 text-center md:col-span-2" required>
                                    <input :name="`resep[${i}][aturan_pakai]`" x-model="r.aturan_pakai" list="aturan-farmasi" class="input col-span-6 py-1.5 text-sm md:col-span-4" placeholder="Aturan pakai">
                                    <div class="col-span-3 flex items-center justify-end gap-2 md:col-span-2">
                                        <span class="text-xs font-semibold text-slate-700" x-text="rupiah(r.harga * r.qty)"></span>
                                        <button type="button" @click="rx.splice(i, 1)" class="text-slate-400 hover:text-rose-600" title="Hapus obat"><x-icon name="trash" class="size-4" /></button>
                                    </div>
                                </div>
                            </template>
                            <p x-show="!rx.length" class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">Semua item obat dihapus — pasien tidak akan menebus obat di farmasi.</p>
                        </div>
                        <datalist id="aturan-farmasi">
                            <option value="3 x 1 sesudah makan"></option>
                            <option value="2 x 1 sesudah makan"></option>
                            <option value="1 x 1 sesudah makan"></option>
                            <option value="3 x 1 sebelum makan"></option>
                            <option value="Bila demam / nyeri"></option>
                            <option value="Oles tipis 2 x sehari"></option>
                        </datalist>
                        <x-field name="catatan" label="Catatan resep" type="textarea" rows="2" :value="old('catatan', $resep->catatan)" placeholder="Catatan untuk etiket / dokter / pasien" />
                        <div>
                            <label class="label">Disetujui dokter <span class="text-rose-500">*</span></label>
                            <select name="dokter_penyetuju_id" class="input" required>
                                <option value="">Pilih dokter yang menyetujui perubahan…</option>
                                @foreach($dokters as $d)
                                    <option value="{{ $d->id }}" @selected((int) old('dokter_penyetuju_id', $k->dokter_id) === $d->id)>{{ $d->nama }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-slate-500">Resep sudah difinalisasi dokter; penggantian obat atau jumlah harus dikonfirmasi dokter dan tercatat di riwayat revisi.</p>
                            @error('dokter_penyetuju_id')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <x-field name="alasan" label="Alasan revisi" required :value="old('alasan')" placeholder="mis. Stok habis/kurang, substitusi generik, atau pasien menebus sebagian" />
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="edit=false" class="btn btn-secondary">Batal</button>
                            <button class="btn btn-primary"><x-icon name="check" class="size-4" /> Simpan Revisi Resep</button>
                        </div>
                    </fieldset></form>
                @elseif($bolehRevisi && $lunas)
                    <form method="POST" action="{{ route('farmasi.revisi', $resep) }}" x-show="edit" @if(! $errors->any()) x-cloak @endif class="border-t border-slate-100 p-5 space-y-4"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
                        @csrf @method('PUT')
                        <div class="rounded-xl bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 ring-1 ring-amber-200">
                            <b>Resep sudah dibayar ({{ $k->pembayaran->no_invoice }}).</b> Farmasi tetap dapat merevisi aturan pakai &amp; catatan. Untuk mengubah jenis atau jumlah obat yang memengaruhi tagihan, minta Kasir melakukan <b>Revisi Pembayaran</b>.
                            @if($u->hasRole('kasir'))
                                <a href="{{ route('kasir.revisi', $k->pembayaran) }}" class="ml-1 font-semibold underline">Buka Revisi Pembayaran →</a>
                            @endif
                        </div>
                        <div class="space-y-2">
                            @foreach($resep->items as $i)
                                <div class="grid items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 sm:grid-cols-2">
                                    <div class="text-sm font-semibold text-slate-800">{{ $i->obat->nama }} <span class="font-normal text-slate-500">({{ $i->qty }} {{ $i->obat->satuan }})</span></div>
                                    <input name="aturan[{{ $i->id }}]" value="{{ old('aturan.'.$i->id, $i->aturan_pakai) }}" class="input py-1.5 text-sm" placeholder="Aturan pakai">
                                </div>
                            @endforeach
                        </div>
                        <x-field name="catatan" label="Catatan resep" type="textarea" rows="2" :value="old('catatan', $resep->catatan)" />
                        <x-field name="alasan" label="Alasan revisi" required :value="old('alasan')" placeholder="mis. Perbaikan dosis / instruksi aturan pakai" />
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="edit=false" class="btn btn-secondary">Batal</button>
                            <button class="btn btn-primary"><x-icon name="check" class="size-4" /> Simpan Revisi Aturan Pakai</button>
                        </div>
                    </fieldset></form>
                @endif

                <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Diagnosa: @foreach($k->diagnosas as $d)<b class="font-mono">{{ $d->icd10->kode }}</b> {{ $d->icd10->nama }}@if(!$loop->last), @endif @endforeach</div>
            </div>

            @if($k->revisis->isNotEmpty())
                <div class="card">
                    <div class="card-head"><div class="card-title">Riwayat revisi</div><span class="text-xs text-slate-400">{{ $k->revisis->count() }} catatan</span></div>
                    <ul class="divide-y divide-slate-100 text-sm">
                        @foreach($k->revisis as $rev)
                            <li class="px-5 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-badge color="amber">{{ $rev->bagianLabel() }}</x-badge>
                                    <span class="font-semibold text-slate-700">{{ $rev->user?->name }}</span>
                                    <span class="ml-auto text-xs text-slate-400">{{ $rev->created_at->translatedFormat('d M Y H:i') }}</span>
                                </div>
                                <div class="mt-1 text-slate-600">{{ $rev->alasan }}</div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <div class="space-y-4">
            <div class="card card-body space-y-3 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">Dokter</span><b>{{ $k->dokter->nama }}</b></div>
                <div class="flex justify-between"><span class="text-slate-500">Poli</span><b>{{ $k->poli->nama }}</b></div>
                <div class="flex justify-between"><span class="text-slate-500">Pembayaran</span>@if($lunas)<b class="text-emerald-600">Lunas · {{ $k->pembayaran->no_invoice }}</b>@else<b class="text-amber-600">Belum dibayar</b>@endif</div>
                <div class="flex justify-between"><span class="text-slate-500">Status</span><b>{{ ucfirst($resep->status) }}</b></div>
                @if($resep->diserahkan_at)<div class="flex justify-between"><span class="text-slate-500">Diserahkan</span><b>{{ $resep->diserahkan_at->format('d/m H:i') }} · {{ $resep->apoteker?->name }}</b></div>@endif
            </div>
            @if($resep->status === 'menunggu' && $resep->items->isNotEmpty())
                <form method="POST" action="{{ route('farmasi.siapkan', $resep) }}"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>@csrf @method('PATCH')<button class="btn btn-secondary w-full py-3"><x-icon name="box" class="size-4" /> Mulai siapkan obat</button></fieldset></form>
            @endif
            @if($resep->status !== 'diserahkan' && $resep->items->isNotEmpty())
                <form method="POST" action="{{ route('farmasi.serahkan', $resep) }}" onsubmit="return confirm('Serahkan obat ke pasien? Stok akan dikurangi.')"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>@csrf @method('PATCH')
                    <button class="btn btn-primary w-full py-3" @disabled(! $lunas)><x-icon name="check" class="size-4" /> Serahkan obat ke pasien</button>
                </fieldset></form>
                @unless($lunas)<p class="text-center text-xs text-amber-600">Pasien harus menyelesaikan pembayaran di kasir terlebih dahulu.</p>@endunless
            @endif
        </div>
    </div>
</x-layouts.app>
