<x-layouts.app title="Resep Masuk">
    <x-page-header title="Resep Masuk" subtitle="Siapkan dan serahkan obat untuk pasien yang telah membayar." />

    <div class="mb-4 flex flex-wrap items-center gap-2">
        @foreach(['aktif' => 'Perlu diproses', 'diserahkan' => 'Sudah diserahkan', 'semua' => 'Semua'] as $s => $l)
            <a href="{{ request()->fullUrlWithQuery(['status' => $s]) }}" @class(['rounded-full px-3.5 py-1.5 text-sm font-semibold ring-1', 'bg-brand-600 text-white ring-brand-600' => $status === $s, 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50' => $status !== $s])>{{ $l }}</a>
        @endforeach
        <form class="ml-auto"><input type="hidden" name="status" value="{{ $status }}"><input type="date" name="tanggal" value="{{ request('tanggal', date('Y-m-d')) }}" class="input w-auto py-1.5" onchange="this.form.submit()"></form>
    </div>

    <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
        @forelse($reseps as $r)
            @php $lunas = (bool) $r->kunjungan->pembayaran; @endphp
            <a href="{{ route('farmasi.show', $r) }}" class="card block p-5 transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="font-mono text-xs text-slate-400">{{ $r->no_resep }}</div>
                        <div class="font-bold text-slate-800">{{ $r->kunjungan->pasien->nama }}</div>
                        <div class="text-xs text-slate-500">{{ $r->kunjungan->poli->nama }} · {{ $r->kunjungan->dokter->nama }}</div>
                    </div>
                    @php $c = ['menunggu' => 'amber', 'disiapkan' => 'sky', 'diserahkan' => 'emerald'][$r->status]; @endphp
                    <x-badge :color="$c">{{ ucfirst($r->status) }}</x-badge>
                </div>
                <div class="mt-3 flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 text-sm">
                    <span><b>{{ $r->items->count() }}</b> item obat</span>
                    @if($lunas)<span class="font-semibold text-emerald-600">✓ Lunas</span>@else<span class="font-semibold text-amber-600">Belum bayar</span>@endif
                </div>
            </a>
        @empty
            <div class="card md:col-span-2 2xl:col-span-3"><x-empty icon="pill" text="Tidak ada resep." /></div>
        @endforelse
    </div>
</x-layouts.app>
