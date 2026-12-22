<x-layouts.app title="Kasir Apotek">
    <x-page-header title="Kasir Apotek (POS)" subtitle="Penjualan obat bebas untuk pembeli umum tanpa resep.">
        <x-slot:actions><a href="{{ route('pos.riwayat') }}" class="btn btn-secondary"><x-icon name="clipboard" class="size-4" /> Riwayat Penjualan</a></x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ route('pos.store') }}" class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_400px]"
          x-data="{
              obats: @js($obats),
              cari: '',
              keranjang: [],
              diskon: {{ (float) old('diskon', 0) }},
              metode: @js(old('metode', 'tunai')),
              dibayar: {{ (float) old('dibayar', 0) }},
              get hasil() {
                  const q = this.cari.trim().toLowerCase();
                  const daftar = q ? this.obats.filter(o => o.nama.toLowerCase().includes(q) || o.kode.toLowerCase().includes(q) || (o.kategori ?? '').toLowerCase().includes(q)) : this.obats;
                  return daftar.slice(0, 40);
              },
              get subtotal() { return this.keranjang.reduce((s, i) => s + i.qty * i.harga, 0) },
              get total() { return Math.max(0, this.subtotal - (+this.diskon || 0)) },
              get kembalian() { return (+this.dibayar || 0) - this.total },
              tambah(o) {
                  if (! o || o.harga <= 0) { return; }
                  const ada = this.keranjang.find(i => i.id === o.id);
                  if (ada) { ada.qty = Math.min(o.stok, ada.qty + 1); } else { this.keranjang.push({ ...o, qty: 1 }); }
                  this.cari = '';
                  this.$nextTick(() => this.$refs.cari.focus());
              },
              enter() { if (this.hasil.length) { this.tambah(this.hasil[0]); } },
              uangPas() { this.dibayar = this.total },
          }">
        @csrf
        <div class="card">
            <div class="border-b border-slate-100 p-4">
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                    <input x-ref="cari" x-model="cari" @keydown.enter.prevent="enter()" autofocus autocomplete="off" class="input pl-9"
                           placeholder="Cari nama / kode obat lalu Enter untuk menambah ke keranjang">
                </div>
            </div>
            <div class="max-h-[60vh] overflow-y-auto">
                <template x-for="o in hasil" :key="o.id">
                    <button type="button" @click="tambah(o)" :disabled="o.harga <= 0"
                            class="flex w-full items-center gap-3 border-b border-slate-50 px-4 py-2.5 text-left hover:bg-brand-50/60 disabled:cursor-not-allowed disabled:opacity-50">
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-semibold text-slate-800" x-text="o.nama"></div>
                            <div class="text-xs text-slate-500"><span class="font-mono" x-text="o.kode"></span> · stok <span x-text="o.stok"></span> <span x-text="o.satuan"></span><span x-show="o.ed"> · ED <span x-text="o.ed"></span></span></div>
                        </div>
                        <div class="text-right">
                            <div class="font-bold text-brand-700" x-text="o.harga > 0 ? rupiah(o.harga) : 'Harga belum diisi'"></div>
                            <div class="text-[11px] text-slate-400">per <span x-text="o.satuan"></span></div>
                        </div>
                    </button>
                </template>
                <div x-show="! hasil.length" class="p-8 text-center text-sm text-slate-500">Obat tidak ditemukan atau stok habis.</div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card">
                <div class="card-head"><div class="card-title">Keranjang</div><span class="text-xs text-slate-500"><b x-text="keranjang.length"></b> item</span></div>
                <div class="divide-y divide-slate-100">
                    <template x-for="(it, i) in keranjang" :key="it.id">
                        <div class="flex items-center gap-2 px-4 py-2.5">
                            <input type="hidden" :name="`items[${i}][obat_id]`" :value="it.id">
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-semibold text-slate-800" x-text="it.nama"></div>
                                <div class="text-xs text-slate-500" x-text="rupiah(it.harga) + ' × ' + it.qty + ' = ' + rupiah(it.harga * it.qty)"></div>
                            </div>
                            <input type="number" min="1" :max="it.stok" :name="`items[${i}][qty]`" x-model.number="it.qty" class="input w-20 py-1 text-right" aria-label="Qty">
                            <button type="button" @click="keranjang.splice(i, 1)" class="text-slate-400 hover:text-rose-600" aria-label="Hapus"><x-icon name="trash" class="size-4" /></button>
                        </div>
                    </template>
                    <div x-show="! keranjang.length" class="p-6 text-center text-sm text-slate-500">Belum ada obat di keranjang.</div>
                </div>
                @error('items')<p class="error px-4 pb-3">{{ $message }}</p>@enderror
            </div>

            <div class="card card-body space-y-3">
                <div class="flex justify-between text-sm"><span class="text-slate-500">Subtotal</span><b x-text="rupiah(subtotal)"></b></div>
                <div class="flex items-center justify-between gap-3 text-sm">
                    <label for="diskon" class="text-slate-500">Diskon (Rp)</label>
                    <input id="diskon" type="number" min="0" name="diskon" x-model.number="diskon" class="input w-36 py-1 text-right">
                </div>
                @error('diskon')<p class="error">{{ $message }}</p>@enderror
                <div class="flex items-center justify-between border-t border-slate-100 pt-3"><span class="font-bold">Total</span><span class="text-2xl font-extrabold text-brand-700" x-text="rupiah(total)"></span></div>

                <div class="grid grid-cols-4 gap-1.5">
                    @foreach(\App\Models\PenjualanBebas::METODE as $k => $l)
                        <label class="cursor-pointer rounded-lg border border-slate-200 px-2 py-1.5 text-center text-xs font-semibold has-checked:border-brand-400 has-checked:bg-brand-50 has-checked:text-brand-800">
                            <input type="radio" name="metode" value="{{ $k }}" x-model="metode" class="sr-only">{{ $l }}
                        </label>
                    @endforeach
                </div>
                <div x-show="metode === 'tunai'" class="space-y-2">
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <label for="dibayar" class="text-slate-500">Uang diterima</label>
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="uangPas()" class="btn btn-ghost btn-sm">Uang pas</button>
                            <input id="dibayar" type="number" min="0" name="dibayar" x-model.number="dibayar" class="input w-36 py-1 text-right">
                        </div>
                    </div>
                    <div class="flex justify-between text-sm"><span class="text-slate-500">Kembalian</span><b :class="kembalian < 0 ? 'text-rose-600' : 'text-emerald-700'" x-text="rupiah(kembalian)"></b></div>
                    @error('dibayar')<p class="error">{{ $message }}</p>@enderror
                </div>

                <details class="text-sm">
                    <summary class="cursor-pointer text-slate-500">Data pembeli (opsional)</summary>
                    <div class="mt-2 grid gap-2">
                        <input name="pembeli_nama" value="{{ old('pembeli_nama') }}" class="input" placeholder="Nama pembeli" maxlength="100">
                        <input name="pembeli_telepon" value="{{ old('pembeli_telepon') }}" class="input" placeholder="No. HP" maxlength="30">
                    </div>
                </details>

                <button class="btn btn-primary w-full py-3" :disabled="! keranjang.length || (metode === 'tunai' && kembalian < 0)">
                    <x-icon name="check" class="size-4" /> Bayar & Cetak Struk
                </button>
            </div>

            <div class="card">
                <div class="card-head">
                    <div class="card-title">Hari ini</div>
                    <span class="text-xs text-slate-500">{{ $ringkasan['jumlah'] }} transaksi · <b class="text-slate-800">{{ rp($ringkasan['total']) }}</b></span>
                </div>
                <ul class="divide-y divide-slate-100 text-sm">
                    @forelse($terakhir as $t)
                        <li class="flex items-center justify-between gap-2 px-4 py-2">
                            <a href="{{ route('pos.struk', $t) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">{{ $t->no_nota }}</a>
                            <span class="text-xs text-slate-500">{{ $t->tanggal->format('H:i') }}</span>
                            <span @class(['font-semibold', 'text-slate-400 line-through' => $t->status === 'batal'])>{{ rp($t->total) }}</span>
                        </li>
                    @empty
                        <li class="p-4 text-center text-xs text-slate-500">Belum ada penjualan.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </form>
</x-layouts.app>
