<x-layouts.app title="Pembayaran" :hideErrors="true">
    @php
        $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
        $nonUmum = $kunjungan->penjamin->jenis !== 'umum';
        $bukaRevisi = $errors->hasAny(['alasan', 'penjamin_id', 'tindakan', 'resep']);
        $txInit = $kunjungan->tindakans->map(fn ($t) => [
            'tindakan_id' => $t->tindakan_id,
            'nama' => $t->tindakan->nama,
            'qty' => (int) $t->qty,
            'tarif' => (float) $t->tarif,
        ])->values()->all();
    @endphp
    <a href="{{ route('kasir.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Kasir</a>

    @if($errors->any())
        <div class="mb-5 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3" x-data="{ edit: {{ $bukaRevisi ? 'true' : 'false' }} }">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head flex-wrap">
                    <div><div class="card-title">{{ $kunjungan->pasien->nama }}</div><div class="text-xs text-slate-500">RM {{ $kunjungan->pasien->no_rm }} · {{ $kunjungan->no_registrasi }} · {{ $kunjungan->poli->nama }}</div></div>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-badge :color="$nonUmum ? 'emerald' : 'slate'">{{ $kunjungan->penjamin->nama }}</x-badge>
                        <button type="button" @click="edit = !edit" class="btn btn-secondary btn-sm">
                            <x-icon name="edit" class="size-4" /> <span x-text="edit ? 'Tutup Revisi' : 'Revisi Penjamin & Tarif'"></span>
                        </button>
                    </div>
                </div>

                <div x-show="!edit">
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Rincian</th><th class="text-center">Qty</th><th class="text-right">Harga</th><th class="text-right">Subtotal</th></tr></thead>
                        <tbody>
                            <tr><td>Jasa konsultasi — {{ $kunjungan->dokter->nama }}</td><td class="text-center">1</td><td class="text-right">{{ $rp($rincian['konsul']) }}</td><td class="text-right">{{ $rp($rincian['konsul']) }}</td></tr>
                            @foreach($kunjungan->tindakans as $t)
                                <tr><td>{{ $t->tindakan->nama }}</td><td class="text-center">{{ $t->qty }}</td><td class="text-right">{{ $rp($t->tarif) }}</td><td class="text-right">{{ $rp($t->subtotal) }}</td></tr>
                            @endforeach
                            @foreach($kunjungan->orderPenunjangs as $o)
                                @foreach($o->items as $pi)
                                    <tr><td><span class="text-slate-400">{{ $o->jenis === 'lab' ? 'Lab' : 'Radiologi' }} ·</span> {{ $pi->tindakan->nama }} @if($o->status !== 'selesai')<span class="text-[11px] text-amber-700">({{ strtolower(\App\Models\OrderPenunjang::STATUS[$o->status][0]) }})</span>@endif</td><td class="text-center">1</td><td class="text-right">{{ $rp($pi->tarif) }}</td><td class="text-right">{{ $rp($pi->tarif) }}</td></tr>
                                @endforeach
                            @endforeach
                            @foreach($kunjungan->resep?->items ?? [] as $r)
                                <tr><td><span class="text-slate-400">Obat ·</span> {{ $r->obat->nama }}</td><td class="text-center">{{ $r->qty }} {{ $r->obat->satuan }}</td><td class="text-right">{{ $rp($r->harga) }}</td><td class="text-right">{{ $rp($r->subtotal) }}</td></tr>
                                @if($r->obat->stok < $r->qty)
                                    <tr><td colspan="4" class="bg-amber-50">@include('kasir.ganti-obat', ['item' => $r])</td></tr>
                                @endif
                            @endforeach
                            @if($rincian['admin'] > 0)
                                <tr><td>Biaya administrasi @if($rincian['layanan_eksekutif'] > 0)<span class="text-xs text-amber-700">(termasuk layanan {{ $kunjungan->poli->nama }} {{ $rp($rincian['layanan_eksekutif']) }})</span>@endif</td><td class="text-center">1</td><td class="text-right">{{ $rp($rincian['admin']) }}</td><td class="text-right">{{ $rp($rincian['admin']) }}</td></tr>
                            @endif
                        </tbody>
                        <tfoot><tr><td colspan="3" class="px-4 py-3 text-right font-bold">Subtotal</td><td class="px-4 py-3 text-right text-base font-extrabold text-slate-800">{{ $rp($rincian['subtotal']) }}</td></tr></tfoot>
                    </table></div>
                </div>

                <form method="POST" action="{{ route('kasir.revisi-tagihan', $kunjungan) }}" x-show="edit" @if(! $bukaRevisi) x-cloak @endif
                      x-data="{ tx: @js($txInit),
                                get totalTx() { return this.tx.reduce((s, r) => s + (Number(r.tarif) || 0) * (Number(r.qty) || 0), 0) },
                                get totalRx() { return {{ (float) ($kunjungan->resep?->items->sum('subtotal') ?? 0) }} } }"
                      class="border-t border-slate-100 p-5 space-y-5">
                    @csrf @method('PUT')

                    <div>
                        <label class="label">Penjamin</label>
                        <select name="penjamin_id" class="input max-w-sm">
                            @foreach($penjamins as $pj)
                                <option value="{{ $pj->id }}" @selected((int) old('penjamin_id', $kunjungan->penjamin_id) === $pj->id)>{{ $pj->nama }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between"><span class="label mb-0">Tindakan</span><span class="text-xs font-bold text-slate-600" x-text="rupiah(totalTx)"></span></div>
                        <p class="text-xs text-slate-500">Kasir hanya dapat menyesuaikan tarif. Jenis &amp; jumlah tindakan mengikuti rekam medis dokter.</p>
                        <template x-for="(t, i) in tx" :key="t.tindakan_id">
                            <div class="grid grid-cols-12 items-center gap-2 rounded-xl bg-slate-50 px-3 py-2">
                                <input type="hidden" :name="`tindakan[${i}][tindakan_id]`" :value="t.tindakan_id">
                                <div class="col-span-12 text-sm font-semibold text-slate-800 sm:col-span-5" x-text="t.nama"></div>
                                <input type="hidden" :name="`tindakan[${i}][qty]`" :value="t.qty">
                                <div class="col-span-3 text-center text-sm sm:col-span-2" x-text="'× ' + t.qty"></div>
                                <input type="number" min="0" :name="`tindakan[${i}][tarif]`" x-model.number="t.tarif" class="input col-span-6 py-1.5 text-right text-sm sm:col-span-3" required>
                                <div class="col-span-3 flex items-center justify-end gap-1 sm:col-span-2">
                                    <span class="text-xs font-semibold" x-text="rupiah(t.tarif * t.qty)"></span>
                                </div>
                            </div>
                        </template>
                        <p x-show="!tx.length" class="text-xs text-slate-400">Tidak ada tindakan.</p>
                    </div>

                    <div class="rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600 ring-1 ring-slate-200">
                        <b>Resep / obat</b> tidak dapat diubah di kasir karena merupakan isi rekam medis dokter.
                        Penggantian obat dilakukan farmasi dengan persetujuan dokter (sebelum pembayaran).
                    </div>

                    <x-field name="alasan" label="Alasan revisi" required :value="old('alasan')" placeholder="mis. Ubah penjamin atau sesuaikan tarif tindakan" />
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="edit=false" class="btn btn-secondary">Batal</button>
                        <button class="btn btn-primary"><x-icon name="check" class="size-4" /> Simpan Revisi Tagihan</button>
                    </div>
                </form>

                @if($kunjungan->diagnosas->isNotEmpty())
                    <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Diagnosa: @foreach($kunjungan->diagnosas as $d)<b class="font-mono">{{ $d->icd10->kode }}</b> {{ $d->icd10->nama }}@if(!$loop->last), @endif @endforeach</div>
                @endif
            </div>

            @if($kunjungan->revisis->isNotEmpty())
                <div class="card">
                    <div class="card-head"><div class="card-title">Riwayat revisi</div><span class="text-xs text-slate-400">{{ $kunjungan->revisis->count() }} catatan</span></div>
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

        <form method="POST" action="{{ route('kasir.store', $kunjungan) }}" class="card h-fit"
              x-data="{ mengirim: false, konsulDefault: {{ $rincian['konsul'] }}, adminDefault: {{ $rincian['admin'] }},
                       konsul: {{ (float) old('biaya_konsul', $rincian['konsul']) }},
                       admin: {{ (float) old('biaya_admin', $rincian['admin']) }},
                       lainnya: {{ $rincian['tindakan'] + $rincian['obat'] }},
                       diskon: {{ (float) old('diskon', 0) }},
                       persenTanggung: {{ $nonUmum ? (float) ($kunjungan->penjamin->persen_tanggungan ?? 100) : 0 }},
                       plafon: @js($nonUmum && $kunjungan->penjamin->plafon_kunjungan !== null ? (float) $kunjungan->penjamin->plafon_kunjungan : null),
                       tanggungManual: @js(old('ditanggung_penjamin') !== null && old('ditanggung_penjamin') !== '' ? (float) old('ditanggung_penjamin') : null),
                       get tanggungOtomatis() { let n = Math.round(this.total * this.persenTanggung / 100); if (this.plafon !== null) { n = Math.min(n, this.plafon) } return Math.max(Math.min(n, this.total), 0) },
                       get tanggung() { return this.tanggungManual ?? this.tanggungOtomatis },
                       set tanggung(v) { this.tanggungManual = v === '' || v === null ? null : +v },
                       metode: @js(old('metode', 'tunai')),
                       bayar: {{ (float) old('bayar', 0) }},
                       ubahBiaya: {{ old('biaya_konsul') !== null || old('biaya_admin') !== null ? 'true' : 'false' }},
                       get sub() { return (+this.konsul || 0) + (+this.admin || 0) + this.lainnya },
                       get total() { return Math.max(this.sub - (+this.diskon || 0), 0) },
                       get tagihan() { return Math.max(this.total - Math.min(+this.tanggung || 0, this.total), 0) },
                       get kembali() { return (+this.bayar || 0) - this.tagihan } }"
              @submit="mengirim = true" @pageshow.window="mengirim = false">
            @csrf
            <div class="card-head">
                <div class="card-title">Pembayaran</div>
                <button type="button" @click="ubahBiaya = !ubahBiaya" class="text-xs font-semibold text-brand-700 hover:underline" x-text="ubahBiaya ? 'Sembunyikan konsul/admin' : 'Ubah konsul/admin'"></button>
            </div>
            <div class="card-body space-y-4">
                <div x-show="ubahBiaya" x-cloak class="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200/80">
                    <div><label class="label">Jasa konsul</label><input type="number" min="0" name="biaya_konsul" x-model.number="konsul" class="input py-1.5"></div>
                    <div><label class="label">Biaya admin</label><input type="number" min="0" name="biaya_admin" x-model.number="admin" class="input py-1.5"></div>
                    <div class="col-span-2" x-show="konsul !== konsulDefault || admin !== adminDefault">
                        <label class="label">Alasan ubah biaya</label>
                        <input name="alasan_biaya" value="{{ old('alasan_biaya') }}" class="input py-1.5 text-xs" placeholder="mis. Kontrol gratis / bebas biaya admin">
                    </div>
                </div>
                <div><label class="label">Diskon</label><input type="number" min="0" name="diskon" x-model.number="diskon" class="input">@error('diskon')<p class="error">{{ $message }}</p>@enderror</div>
                @if($nonUmum)
                    <div><label class="label">Ditanggung {{ $kunjungan->penjamin->nama }}</label><input type="number" min="0" name="ditanggung_penjamin" x-model.number="tanggung" class="input"><p class="hint">Otomatis {{ (float) ($kunjungan->penjamin->persen_tanggungan ?? 100) }}% dari total{{ $kunjungan->penjamin->plafon_kunjungan !== null ? ', plafon Rp '.number_format($kunjungan->penjamin->plafon_kunjungan, 0, ',', '.') : '' }}. Bisa diubah; kosongkan untuk kembali otomatis.</p></div>
                @endif
                <div class="rounded-2xl bg-brand-50 p-4 text-center ring-1 ring-brand-100">
                    <div class="text-xs font-semibold uppercase tracking-wider text-brand-700">Tagihan pasien</div>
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
                        @foreach([50000, 100000, 200000] as $n)<button type="button" @click="bayar = {{ $n }}" class="btn btn-secondary btn-sm">{{ number_format($n / 1000) }}rb</button>@endforeach
                    </div>
                    @error('bayar')<p class="error">{{ $message }}</p>@enderror
                    <div class="mt-3 flex justify-between text-sm"><span class="text-slate-500">Kembalian</span><b :class="kembali < 0 ? 'text-rose-600' : 'text-emerald-600'" x-text="rupiah(kembali)"></b></div>
                </div>
            </div>
            <div class="border-t border-slate-100 p-5">
                <button class="btn btn-primary w-full py-3" :disabled="mengirim || (metode === 'tunai' && tagihan > 0 && kembali < 0)"><x-icon name="check" class="size-4" /> Simpan Pembayaran</button>
            </div>
        </form>
    </div>
</x-layouts.app>
