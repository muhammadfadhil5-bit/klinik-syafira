<x-layouts.app title="Pesanan ke Apotek">
    <x-page-header title="Pesanan Obat ke Apotek" subtitle="Outlet klinik memesan ke outlet apotek, disetujui manajemen pusat, lalu dikirim lewat transfer stok.">
        @if($bisaPesan)
            <x-slot:actions><a href="{{ route('erp.pesanan.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buat Pesanan</a></x-slot:actions>
        @endif
    </x-page-header>

    @if($menunggu > 0)
        <a href="{{ route('erp.pesanan.index', ['status' => 'diajukan']) }}" class="mb-4 flex items-center gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200 hover:bg-amber-100">
            <x-icon name="alert" class="size-4" /> <b>{{ $menunggu }}</b> pesanan menunggu persetujuan Anda.
        </a>
    @endif

    <div class="card">
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <select name="status" class="input w-auto" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach(\App\Models\PesananInternal::STATUS as $k => [$l])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
            </select>
            @if(auth()->user()->bisaKonsolidasi())
                <select name="lingkup" class="input w-auto" onchange="this.form.submit()">
                    <option value="semua" @selected($semua)>Semua outlet</option>
                    <option value="outlet" @selected(! $semua)>Outlet {{ $outletAktif->kode }} saja</option>
                </select>
            @endif
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>No. Pesanan</th><th>Tanggal</th><th>Pemesan → Apotek</th><th class="text-right">Item</th><th>Diajukan oleh</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($pesanans as $p)
                    <tr>
                        <td class="font-mono text-sm font-semibold">{{ $p->no_pesanan }}</td>
                        <td>{{ $p->tanggal->translatedFormat('d M Y') }}</td>
                        <td>
                            <span class="font-mono font-bold text-brand-700">{{ $p->pemesan->kode }}</span> {{ $p->pemesan->nama }}
                            <span class="mx-1 text-slate-400">→</span>
                            <span class="font-mono font-bold text-emerald-700">{{ $p->pemasok->kode }}</span> {{ $p->pemasok->nama }}
                        </td>
                        <td class="text-right">{{ $p->items_count }}</td>
                        <td class="text-sm">{{ $p->user?->name ?? '—' }}</td>
                        <td><x-badge :color="\App\Models\PesananInternal::STATUS[$p->status][1]">{{ \App\Models\PesananInternal::STATUS[$p->status][0] }}</x-badge></td>
                        <td class="text-right"><a href="{{ route('erp.pesanan.show', $p) }}" class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /></a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="box" text="Belum ada pesanan obat ke apotek." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($pesanans->hasPages())<div class="border-t border-slate-100 p-4">{{ $pesanans->links() }}</div>@endif
    </div>
</x-layouts.app>
