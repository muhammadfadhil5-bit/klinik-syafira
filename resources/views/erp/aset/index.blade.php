<x-layouts.app title="Aset">
    <div x-data="{ modal: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-page-header title="Aset & Penyusutan" subtitle="Aset tetap outlet, penyusutan garis lurus otomatis ke jurnal.">
            <x-slot:actions>
                @if(auth()->user()->hasRole('keuangan'))
                    <button @click="modal=true" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Aset</button>
                @endif
            </x-slot:actions>
        </x-page-header>
        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <x-stat label="Harga perolehan" :value="rp($asets->sum('harga_perolehan'))" icon="building" color="brand" :sub="$asets->count().' aset'" />
            <x-stat label="Akumulasi penyusutan" :value="rp($asets->sum(fn ($a) => $a->akumulasi()))" icon="bar" color="amber" />
            <x-stat label="Nilai buku" :value="rp($asets->sum(fn ($a) => $a->nilaiBuku()))" icon="chart" color="emerald" :sub="$periodeTerakhir ? 'Disusutkan s.d. '.$periodeTerakhir : 'Belum pernah disusutkan'" />
        </div>
        @if(auth()->user()->hasRole('keuangan'))
            <form method="POST" action="{{ route('erp.aset.susutkan') }}" class="card mb-6 flex flex-wrap items-end gap-3 p-4">@csrf
                <x-field name="periode" label="Jalankan penyusutan periode" type="month" :value="today()->subMonthNoOverflow()->format('Y-m')" required />
                <button class="btn btn-secondary"><x-icon name="refresh" class="size-4" /> Susutkan</button>
                <p class="text-xs text-slate-500">Aman diulang: setiap aset hanya disusutkan sekali per periode.</p>
            </form>
        @endif
        <div class="card overflow-x-auto"><table class="table">
            <thead><tr><th>Kode / Aset</th><th>Kategori</th><th>Perolehan</th><th class="text-right">Harga</th><th class="text-right">Susut/bulan</th><th class="text-right">Akumulasi</th><th class="text-right">Nilai buku</th><th>Kondisi</th></tr></thead>
            <tbody>
            @forelse($asets as $a)
                <tr @class(['opacity-50' => ! $a->is_active])><td><span class="font-mono text-xs text-slate-500">{{ $a->kode }}</span><div class="font-semibold">{{ $a->nama }}</div><div class="text-xs text-slate-400">{{ $a->lokasi }}</div></td>
                    <td>{{ \App\Models\Aset::KATEGORI[$a->kategori] ?? $a->kategori }}</td>
                    <td>{{ $a->tgl_perolehan->translatedFormat('M Y') }}<div class="text-xs text-slate-400">{{ $a->umur_bulan }} bln</div></td>
                    <td class="text-right">{{ rp($a->harga_perolehan) }}</td><td class="text-right">{{ rp($a->susutPerBulan()) }}</td>
                    <td class="text-right">{{ rp($a->akumulasi()) }}</td><td class="text-right font-bold">{{ rp($a->nilaiBuku()) }}</td>
                    <td><x-badge :color="['baik' => 'emerald', 'perbaikan' => 'amber', 'rusak' => 'rose'][$a->kondisi]">{{ \App\Models\Aset::KONDISI[$a->kondisi] }}</x-badge></td></tr>
            @empty
                <tr><td colspan="8"><x-empty icon="building" text="Belum ada aset." /></td></tr>
            @endforelse
            </tbody></table></div>

        <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @keydown.escape.window="modal=false">
            <form method="POST" action="{{ route('erp.aset.store') }}" class="card w-full max-w-2xl" @click.outside="modal=false">@csrf
                <div class="card-head"><div class="card-title">Tambah Aset</div><button type="button" @click="modal=false" class="text-slate-400"><x-icon name="x" class="size-5" /></button></div>
                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <x-field name="kode" label="Kode aset" required placeholder="mis. AST-A-001" />
                    <x-field name="kategori" label="Kategori" type="select" :options="\App\Models\Aset::KATEGORI" required />
                    <x-field name="nama" label="Nama aset" required class="sm:col-span-2" />
                    <x-field name="tgl_perolehan" label="Tanggal perolehan" type="date" :value="today()->format('Y-m-d')" required />
                    <x-field name="harga_perolehan" label="Harga perolehan" type="number" min="1" required />
                    <x-field name="umur_bulan" label="Umur manfaat (bulan)" type="number" min="1" value="60" required />
                    <x-field name="nilai_residu" label="Nilai residu" type="number" min="0" value="0" />
                    <x-field name="lokasi" label="Lokasi" />
                    <x-field name="kondisi" label="Kondisi" type="select" :options="\App\Models\Aset::KONDISI" />
                    <x-field name="sumber_dana" label="Sumber dana" type="select" :options="\App\Models\Aset::SUMBER" class="sm:col-span-2" />
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-4"><button type="button" @click="modal=false" class="btn btn-secondary">Batal</button><button class="btn btn-primary">Simpan</button></div>
            </form>
        </div>
    </div>
</x-layouts.app>
