<x-layouts.app title="Buat Stok Opname">
    @php
        $init = $obats->map(fn ($o) => [
            'obat_id' => $o->id,
            'kode' => $o->kode,
            'nama' => $o->nama,
            'satuan' => $o->satuan,
            'stok_sistem' => (int) $o->stok,
            'stok_fisik' => (int) $o->stok,
            'harga_beli' => (float) $o->harga_beli,
            'keterangan' => '',
        ])->values()->all();
    @endphp
    <x-page-header title="Stok Opname Massal" subtitle="Masukkan jumlah stok fisik hasil hitung gudang; item berselisih otomatis disesuaikan & dijurnal.">
        <x-slot:actions><a href="{{ route('erp.inventory.opname.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ route('erp.inventory.opname.store') }}" class="card"
          x-data="{ rows: @js($init), cari: '',
                    get jmlSelisih() { return this.rows.filter(r => (+r.stok_fisik || 0) !== r.stok_sistem).length },
                    get nilaiSelisih() { return this.rows.reduce((s, r) => s + ((+r.stok_fisik || 0) - r.stok_sistem) * r.harga_beli, 0) } }">
        @csrf
        <div class="card-body grid gap-4 border-b border-slate-100 sm:grid-cols-3">
            <x-field name="tanggal" label="Tanggal opname" type="date" :value="today()->format('Y-m-d')" required />
            <x-field name="catatan" label="Catatan" placeholder="mis. Opname akhir bulan" class="sm:col-span-2" />
            <div class="sm:col-span-3 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 px-4 py-2.5 text-sm">
                <input x-model="cari" class="input max-w-xs py-1.5" placeholder="Filter nama / kode obat…">
                <div class="flex flex-wrap gap-4">
                    <span>Item berselisih: <b x-text="jmlSelisih"></b></span>
                    <span>Estimasi selisih nilai: <b :class="nilaiSelisih < 0 ? 'text-rose-600' : (nilaiSelisih > 0 ? 'text-emerald-700' : '')" x-text="(nilaiSelisih > 0 ? '+' : '') + rupiah(nilaiSelisih)"></b></span>
                </div>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>SKU / Obat</th><th class="text-right">Stok Sistem</th><th class="w-32 text-right">Stok Fisik</th><th class="text-right">Selisih</th><th class="text-right">Nilai Selisih</th><th>Keterangan</th></tr></thead>
                <tbody>
                <template x-for="(r, i) in rows" :key="r.obat_id">
                    <tr x-show="!cari || r.nama.toLowerCase().includes(cari.toLowerCase()) || r.kode.toLowerCase().includes(cari.toLowerCase())">
                        <td>
                            <input type="hidden" :name="`items[${i}][obat_id]`" :value="r.obat_id">
                            <div class="font-semibold text-slate-800" x-text="r.nama"></div>
                            <div class="font-mono text-xs text-slate-400" x-text="r.kode + ' · ' + rupiah(r.harga_beli)"></div>
                        </td>
                        <td class="text-right"><span x-text="r.stok_sistem"></span> <span class="text-xs text-slate-400" x-text="r.satuan"></span></td>
                        <td><input type="number" min="0" :name="`items[${i}][stok_fisik]`" x-model.number="r.stok_fisik" class="input py-1.5 text-right" required></td>
                        <td class="text-right font-bold" :class="((+r.stok_fisik || 0) - r.stok_sistem) < 0 ? 'text-rose-600' : (((+r.stok_fisik || 0) - r.stok_sistem) > 0 ? 'text-emerald-700' : 'text-slate-400')"
                            x-text="(((+r.stok_fisik || 0) - r.stok_sistem) > 0 ? '+' : '') + ((+r.stok_fisik || 0) - r.stok_sistem)"></td>
                        <td class="text-right text-xs font-semibold" x-text="rupiah(((+r.stok_fisik || 0) - r.stok_sistem) * r.harga_beli)"></td>
                        <td><input :name="`items[${i}][keterangan]`" x-model="r.keterangan" class="input py-1.5 text-xs" placeholder="Opsional"></td>
                    </tr>
                </template>
                </tbody>
            </table>
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4">
            <button class="btn btn-primary" onclick="return confirm('Simpan hasil stok opname? Stok item berselisih akan langsung disesuaikan dan dijurnal.')"><x-icon name="check" class="size-4" /> Posting Stok Opname</button>
        </div>
    </form>
</x-layouts.app>
