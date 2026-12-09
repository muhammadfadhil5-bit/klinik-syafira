<x-layouts.app title="Stok Obat">
    <x-page-header title="Stok Obat" subtitle="Kelola daftar obat, harga, dan persediaan.">
        <x-slot:actions><a href="{{ route('obat.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Obat</a></x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Total item obat" :value="$obats->total()" icon="box" />
        <x-stat label="Stok menipis" :value="\App\Models\Obat::active()->menipis()->count()" icon="alert" color="rose" :href="route('obat.index', ['filter' => 'menipis'])" />
        <x-stat label="Nilai persediaan" :value="'Rp '.number_format($nilaiStok, 0, ',', '.')" icon="wallet" color="emerald" sub="Berdasarkan harga beli" />
    </div>

    <div class="card">
        <form class="flex flex-wrap gap-3 border-b border-slate-100 p-4">
            <div class="relative min-w-60 flex-1"><x-icon name="search" class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" /><input name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Cari nama / kode obat…"></div>
            <select name="kategori" class="input w-auto"><option value="">Semua kategori</option>@foreach($kategoris as $k)<option @selected(request('kategori')==$k)>{{ $k }}</option>@endforeach</select>
            <select name="filter" class="input w-auto"><option value="">Semua stok</option><option value="menipis" @selected(request('filter')=='menipis')>Stok menipis</option><option value="expired" @selected(request('filter')=='expired')>Kedaluwarsa ≤ 3 bulan</option></select>
            <button class="btn btn-secondary">Filter</button>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Kode</th><th>Nama Obat</th><th>Kategori</th><th class="text-right">Harga Jual</th><th class="text-center">Stok</th><th>Kedaluwarsa</th><th></th></tr></thead>
                <tbody>
                @forelse($obats as $o)
                    <tr @class(['opacity-50' => ! $o->is_active])>
                        <td class="font-mono text-xs">{{ $o->kode }}</td>
                        <td><div class="font-semibold text-slate-800">{{ $o->nama }}</div>@unless($o->is_active)<span class="text-xs text-slate-400">Nonaktif</span>@endunless</td>
                        <td>{{ $o->kategori }}</td>
                        <td class="text-right">Rp {{ number_format($o->harga_jual, 0, ',', '.') }}</td>
                        <td class="text-center">
                            <span @class(['inline-block min-w-14 rounded-lg px-2 py-1 text-sm font-bold', 'bg-rose-50 text-rose-700' => $o->isMenipis(), 'bg-slate-100 text-slate-700' => ! $o->isMenipis()])>{{ $o->stok }}</span>
                            <div class="text-[11px] text-slate-400">{{ $o->satuan }}</div>
                        </td>
                        <td>
                            @if($o->expired_at)
                                <span @class(['text-sm', 'font-semibold text-rose-600' => $o->expired_at->lte(today()->addMonths(3))])>{{ $o->expired_at->translatedFormat('M Y') }}</span>
                            @else — @endif
                        </td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1" x-data>
                                <a href="{{ route('obat.kartu-stok', $o) }}" class="btn btn-ghost btn-sm" title="Kartu stok & mutasi"><x-icon name="layers" class="size-4" /></a>
                                <a href="{{ route('obat.edit', $o) }}" class="btn btn-ghost btn-sm" title="Ubah"><x-icon name="edit" class="size-4" /></a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="box" text="Obat tidak ditemukan." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($obats->hasPages())<div class="border-t border-slate-100 p-4">{{ $obats->links() }}</div>@endif
    </div>
</x-layouts.app>
