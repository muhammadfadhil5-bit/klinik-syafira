<x-layouts.app title="Kartu Stok {{ $obat->nama }}">
    <a href="{{ route('obat.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Stok obat</a>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6">
            <div class="card p-5">
                <div class="font-mono text-xs text-slate-400">{{ $obat->kode }}</div>
                <div class="text-lg font-extrabold text-slate-800">{{ $obat->nama }}</div>
                <div class="text-sm text-slate-500">{{ $obat->kategori }}</div>
                <div class="mt-4 rounded-2xl {{ $obat->isMenipis() ? 'bg-rose-50 text-rose-700' : 'bg-brand-50 text-brand-700' }} p-4 text-center">
                    <div class="text-xs font-semibold uppercase tracking-wider">Stok saat ini</div>
                    <div class="text-4xl font-black">{{ $obat->stok }}</div>
                    <div class="text-sm">{{ $obat->satuan }} · minimal {{ $obat->stok_minimal }}</div>
                </div>
            </div>
            <form method="POST" action="{{ route('obat.mutasi', $obat) }}" class="card" x-data="{ jenis: 'masuk' }">
                @csrf
                <div class="card-head"><div class="card-title">Mutasi stok</div></div>
                <div class="card-body space-y-4">
                    <div class="grid grid-cols-3 gap-2">
                        @foreach(['masuk' => 'Masuk', 'keluar' => 'Keluar', 'koreksi' => 'Stok opname'] as $v => $l)
                            <label class="cursor-pointer rounded-xl py-2 text-center text-xs font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400"><input type="radio" name="jenis" value="{{ $v }}" x-model="jenis" class="sr-only">{{ $l }}</label>
                        @endforeach
                    </div>
                    <div>
                        <label class="label" x-text="jenis === 'koreksi' ? 'Jumlah stok fisik' : 'Jumlah'"></label>
                        <input type="number" name="qty" min="0" required class="input">
                        <p class="hint" x-show="jenis==='koreksi'">Stok akan disesuaikan ke jumlah fisik yang dihitung.</p>
                    </div>
                    <x-field name="keterangan" label="Keterangan" required placeholder="mis. Pembelian dari PBF / obat rusak" />
                </div>
                <div class="border-t border-slate-100 p-5"><button class="btn btn-primary w-full">Simpan mutasi</button></div>
            </form>
        </div>
        <div class="card xl:col-span-2">
            <div class="card-head"><div class="card-title">Riwayat mutasi</div></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Waktu</th><th>Jenis</th><th class="text-right">Qty</th><th class="text-right">Stok akhir</th><th>Keterangan</th><th>Petugas</th></tr></thead>
                    <tbody>
                    @forelse($mutasis as $m)
                        <tr>
                            <td class="whitespace-nowrap text-xs">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                            <td><x-badge :color="['masuk' => 'emerald', 'keluar' => 'rose', 'koreksi' => 'amber'][$m->jenis] ?? 'slate'">{{ ucfirst($m->jenis) }}</x-badge></td>
                            <td @class(['text-right font-bold', 'text-emerald-600' => $m->qty > 0, 'text-rose-600' => $m->qty < 0])>{{ $m->qty > 0 ? '+' : '' }}{{ $m->qty }}</td>
                            <td class="text-right">{{ $m->stok_akhir }}</td>
                            <td class="text-sm">{{ $m->keterangan }} @if($m->referensi)<span class="font-mono text-xs text-slate-400">{{ $m->referensi }}</span>@endif</td>
                            <td class="text-xs text-slate-500">{{ $m->user?->name ?? 'Sistem' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="layers" text="Belum ada mutasi." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($mutasis->hasPages())<div class="border-t border-slate-100 p-4">{{ $mutasis->links() }}</div>@endif
        </div>
    </div>
</x-layouts.app>
