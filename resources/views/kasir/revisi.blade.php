<x-layouts.app title="Revisi {{ $pembayaran->no_invoice }}" :hideErrors="true">
    @php
        $txInit = $kunjungan->tindakans->map(fn ($t) => [
            'tindakan_id' => $t->tindakan_id,
            'nama' => $t->tindakan->nama,
            'qty' => (int) $t->qty,
            'tarif' => (float) $t->tarif,
        ])->values()->all();
        $rxInit = ($kunjungan->resep?->items ?? collect())->map(fn ($r) => [
            'obat_id' => $r->obat_id,
            'nama' => $r->obat->nama,
            'satuan' => $r->obat->satuan,
            'stok' => (int) $r->obat->stok,
            'qty' => (int) $r->qty,
            'harga' => (float) $r->obat->harga_jual,
            'aturan_pakai' => (string) ($r->aturan_pakai ?? ''),
        ])->values()->all();
    @endphp
    <a href="{{ route('kasir.invoice', $pembayaran) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Invoice {{ $pembayaran->no_invoice }}</a>

    <x-page-header :title="'Revisi Pembayaran '.$pembayaran->no_invoice" :subtitle="$kunjungan->pasien->nama.' · RM '.$kunjungan->pasien->no_rm.' · '.$kunjungan->poli->nama.' · '.$kunjungan->dokter->nama" />

    @if($errors->any())
        <div class="mb-5 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <div class="mb-5 flex items-start gap-2.5 rounded-xl bg-sky-50 px-4 py-3 text-xs text-sky-900 ring-1 ring-sky-200">
        <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
        <span>Perubahan nominal atau metode pembayaran otomatis membuat <b>jurnal pembalik</b> dan <b>jurnal revisi</b> di akuntansi agar buku besar tetap seimbang.</span>
    </div>

    <form method="POST" action="{{ route('kasir.revisi.update', $pembayaran) }}"
          x-data="{ tx: @js($txInit), rx: @js($rxInit),
                   resepTerkunci: @js($resepTerkunci),
                   biayaObatTetap: {{ (float) $pembayaran->biaya_obat }},
                   totalLama: {{ (float) $pembayaran->total }},
                   konsul: {{ (float) old('biaya_konsul', $pembayaran->biaya_konsul) }},
                   admin: {{ (float) old('biaya_admin', $pembayaran->biaya_admin) }},
                   diskon: {{ (float) old('diskon', $pembayaran->diskon) }},
                   tanggung: {{ (float) old('ditanggung_penjamin', $pembayaran->ditanggung_penjamin) }},
                   metode: @js(old('metode', $pembayaran->metode === 'penjamin' ? 'tunai' : $pembayaran->metode)),
                   bayar: {{ (float) old('bayar', $pembayaran->bayar) }},
                   addTx(t) { const ex = this.tx.find(x => x.tindakan_id === t.id); if (ex) { ex.qty++ } else { this.tx.push({ tindakan_id: t.id, nama: t.nama, qty: 1, tarif: Number(t.tarif) }) } },
                   addRx(o) { const ex = this.rx.find(x => x.obat_id === o.id); if (ex) { ex.qty++ } else { this.rx.push({ obat_id: o.id, nama: o.nama, satuan: o.satuan, stok: Number(o.stok), qty: 1, harga: Number(o.harga_jual), aturan_pakai: '3 x 1 sesudah makan' }) } },
                   get totalTx() { return this.tx.reduce((s, r) => s + (Number(r.tarif) || 0) * (Number(r.qty) || 0), 0) },
                   get totalRx() { return this.resepTerkunci ? this.biayaObatTetap : this.rx.reduce((s, r) => s + (Number(r.harga) || 0) * (Number(r.qty) || 0), 0) },
                   get sub() { return (+this.konsul || 0) + (+this.admin || 0) + this.totalTx + this.totalRx },
                   get total() { return Math.max(this.sub - (+this.diskon || 0), 0) },
                   get tagihan() { return Math.max(this.total - Math.min(+this.tanggung || 0, this.total), 0) },
                   get kembali() { return (+this.bayar || 0) - this.tagihan },
                   get selisih() { return this.total - this.totalLama } }"
          class="grid gap-6 xl:grid-cols-3">
        @csrf @method('PUT')
        <input type="hidden" name="tindakan_form" value="1">
        @unless($resepTerkunci)<input type="hidden" name="resep_form" value="1">@endunless

        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Penjamin &amp; Komponen Biaya</div></div>
                <div class="card-body grid gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label">Penjamin</label>
                        <select name="penjamin_id" class="input">
                            @foreach($penjamins as $pj)
                                <option value="{{ $pj->id }}" @selected((int) old('penjamin_id', $kunjungan->penjamin_id) === $pj->id)>{{ $pj->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div><label class="label">Jasa konsultasi</label><input type="number" min="0" name="biaya_konsul" x-model.number="konsul" class="input" required></div>
                    <div><label class="label">Biaya administrasi</label><input type="number" min="0" name="biaya_admin" x-model.number="admin" class="input" required></div>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div class="card-title">Tindakan</div><span class="text-sm font-bold text-slate-700" x-text="rupiah(totalTx)"></span></div>
                <div class="card-body space-y-3">
                    <div x-data="lookup('{{ route('lookup.tindakan') }}')" class="relative">
                        <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" class="input" placeholder="Cari tindakan…">
                        <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-56 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                            <template x-for="t in items" :key="t.id">
                                <button type="button" @click="addTx(t); q=''; open=false" class="flex w-full justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50">
                                    <span x-text="t.nama"></span><span class="text-xs text-slate-500" x-text="rupiah(t.tarif)"></span>
                                </button>
                            </template>
                            <div x-show="!items.length" class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan.</div>
                        </div>
                    </div>
                    <template x-for="(t, i) in tx" :key="t.tindakan_id">
                        <div class="grid grid-cols-12 items-center gap-2 rounded-xl bg-slate-50 px-3 py-2">
                            <input type="hidden" :name="`tindakan[${i}][tindakan_id]`" :value="t.tindakan_id">
                            <div class="col-span-12 text-sm font-semibold text-slate-800 sm:col-span-5" x-text="t.nama"></div>
                            <input type="number" min="1" max="99" :name="`tindakan[${i}][qty]`" x-model.number="t.qty" class="input col-span-3 py-1.5 text-center sm:col-span-2" required>
                            <input type="number" min="0" :name="`tindakan[${i}][tarif]`" x-model.number="t.tarif" class="input col-span-6 py-1.5 text-right text-sm sm:col-span-3" required>
                            <div class="col-span-3 flex items-center justify-end gap-1 sm:col-span-2">
                                <span class="text-xs font-semibold" x-text="rupiah(t.tarif * t.qty)"></span>
                                <button type="button" @click="tx.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button>
                            </div>
                        </div>
                    </template>
                    <p x-show="!tx.length" class="text-xs text-slate-400">Tidak ada tindakan.</p>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <div class="card-title">Resep / Obat</div>
                    <span class="text-sm font-bold text-slate-700" x-text="rupiah(totalRx)"></span>
                </div>
                <div class="card-body space-y-3">
                    @if($resepTerkunci)
                        <div class="rounded-xl bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 ring-1 ring-amber-200">
                            Obat sudah diserahkan di farmasi ({{ $kunjungan->resep->diserahkan_at?->format('d/m H:i') }}) sehingga item resep terkunci. Komponen pembayaran lainnya tetap dapat direvisi.
                        </div>
                        <ul class="divide-y divide-slate-100 text-sm">
                            @foreach($kunjungan->resep->items as $r)
                                <li class="flex justify-between py-2"><span>{{ $r->obat->nama }} × {{ $r->qty }} {{ $r->obat->satuan }}</span><b>{{ rp($r->subtotal) }}</b></li>
                            @endforeach
                        </ul>
                    @else
                        <div x-data="lookup('{{ route('lookup.obat') }}')" class="relative">
                            <input x-model="q" @input.debounce.250ms="search" @click.outside="open=false" class="input" placeholder="Cari obat…">
                            <div x-show="open" x-cloak class="absolute z-10 mt-1 max-h-56 w-full overflow-y-auto rounded-xl bg-white p-1 shadow-lg ring-1 ring-slate-200">
                                <template x-for="o in items" :key="o.id">
                                    <button type="button" @click="if (o.stok > 0) { addRx(o); q=''; open=false }" :class="o.stok <= 0 && 'opacity-50 cursor-not-allowed'" class="flex w-full justify-between gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-brand-50">
                                        <span x-text="o.nama"></span><span class="text-xs text-slate-500" x-text="'stok ' + o.stok + ' ' + o.satuan + ' · ' + rupiah(o.harga_jual)"></span>
                                    </button>
                                </template>
                                <div x-show="!items.length" class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan.</div>
                            </div>
                        </div>
                        <template x-for="(r, i) in rx" :key="r.obat_id">
                            <div class="grid grid-cols-12 items-center gap-2 rounded-xl bg-slate-50 px-3 py-2">
                                <input type="hidden" :name="`resep[${i}][obat_id]`" :value="r.obat_id">
                                <div class="col-span-12 sm:col-span-4">
                                    <div class="text-sm font-semibold text-slate-800" x-text="r.nama"></div>
                                    <div class="text-xs" :class="r.qty > r.stok ? 'font-semibold text-rose-600' : 'text-slate-400'" x-text="'stok ' + r.stok + ' ' + r.satuan"></div>
                                </div>
                                <input type="number" min="1" max="999" :name="`resep[${i}][qty]`" x-model.number="r.qty" class="input col-span-3 py-1.5 text-center sm:col-span-2" required>
                                <input :name="`resep[${i}][aturan_pakai]`" x-model="r.aturan_pakai" class="input col-span-6 py-1.5 text-sm sm:col-span-4" placeholder="Aturan pakai">
                                <div class="col-span-3 flex items-center justify-end gap-1 sm:col-span-2">
                                    <span class="text-xs font-semibold" x-text="rupiah(r.harga * r.qty)"></span>
                                    <button type="button" @click="rx.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button>
                                </div>
                            </div>
                        </template>
                        <p x-show="!rx.length" class="text-xs text-slate-400">Tidak ada obat.</p>
                        <x-field name="catatan_resep" label="Catatan resep" :value="old('catatan_resep', $kunjungan->resep?->catatan)" placeholder="Opsional" />
                    @endif
                </div>
            </div>

            @if($kunjungan->revisis->isNotEmpty())
                <div class="card">
                    <div class="card-head"><div class="card-title">Riwayat revisi</div></div>
                    <ul class="divide-y divide-slate-100 text-sm">
                        @foreach($kunjungan->revisis as $rev)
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

        <div class="card h-fit">
            <div class="card-head"><div class="card-title">Ringkasan Revisi</div></div>
            <div class="card-body space-y-4">
                <div class="space-y-1 text-sm">
                    <div class="flex justify-between"><span class="text-slate-500">Subtotal baru</span><b x-text="rupiah(sub)"></b></div>
                    <div class="flex justify-between"><span class="text-slate-500">Total invoice lama</span><span>{{ rp($pembayaran->total) }}</span></div>
                    <div class="flex justify-between" x-show="selisih !== 0">
                        <span class="text-slate-500">Selisih</span>
                        <b :class="selisih > 0 ? 'text-amber-700' : 'text-emerald-700'" x-text="(selisih > 0 ? '+' : '-') + rupiah(Math.abs(selisih))"></b>
                    </div>
                </div>
                <div><label class="label">Diskon</label><input type="number" min="0" name="diskon" x-model.number="diskon" class="input"></div>
                <div><label class="label">Ditanggung penjamin</label><input type="number" min="0" name="ditanggung_penjamin" x-model.number="tanggung" class="input"></div>
                <div class="rounded-2xl bg-brand-50 p-4 text-center ring-1 ring-brand-100">
                    <div class="text-xs font-semibold uppercase tracking-wider text-brand-700">Tagihan pasien baru</div>
                    <div class="mt-1 text-3xl font-black text-brand-800" x-text="rupiah(tagihan)"></div>
                </div>
                <div x-show="tagihan > 0">
                    <span class="label">Metode bayar</span>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(collect(\App\Models\Pembayaran::METODE)->except('penjamin') as $k => $v)
                            <label class="cursor-pointer rounded-xl py-2 text-center text-sm font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400">
                                <input type="radio" name="metode" value="{{ $k }}" x-model="metode" class="sr-only">{{ $v }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <input type="hidden" name="metode" value="penjamin" :disabled="tagihan > 0">
                <div x-show="tagihan > 0 && metode === 'tunai'">
                    <label class="label">Uang diterima</label>
                    <input type="number" min="0" name="bayar" x-model.number="bayar" class="input text-lg font-bold">
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <button type="button" @click="bayar = tagihan" class="btn btn-secondary btn-sm">Uang pas</button>
                    </div>
                    <div class="mt-2 flex justify-between text-sm"><span class="text-slate-500">Kembalian</span><b :class="kembali < 0 ? 'text-rose-600' : 'text-emerald-600'" x-text="rupiah(kembali)"></b></div>
                </div>
                <x-field name="alasan" label="Alasan revisi" required :value="old('alasan')" placeholder="mis. Ganti metode bayar, koreksi diskon, atau revisi obat" />
            </div>
            <div class="border-t border-slate-100 p-5">
                <button class="btn btn-primary w-full py-3" :disabled="metode === 'tunai' && tagihan > 0 && kembali < 0"><x-icon name="check" class="size-4" /> Simpan Revisi Pembayaran</button>
            </div>
        </div>
    </form>
</x-layouts.app>
