<x-layouts.app title="Riwayat Penjualan">
    <x-page-header title="Riwayat Penjualan Bebas" :subtitle="'Penjualan kasir apotek tanggal '.$tanggal->translatedFormat('d F Y')">
        <x-slot:actions><a href="{{ route('pos.index') }}" class="btn btn-primary"><x-icon name="wallet" class="size-4" /> Kasir Apotek</a></x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Transaksi" :value="$ringkasan['jumlah']" icon="ticket" />
        <x-stat label="Omzet" :value="rp($ringkasan['omzet'])" icon="wallet" color="emerald" />
        <x-stat label="Diskon" :value="rp($ringkasan['diskon'])" icon="chart" color="amber" />
        <x-stat label="Laba kotor" :value="rp($ringkasan['laba_kotor'])" icon="activity" color="violet"
                :sub="$ringkasan['per_metode']->map(fn ($v, $k) => (\App\Models\PenjualanBebas::METODE[$k] ?? $k).' '.rp($v))->join(' · ')" />
    </div>

    <div class="card">
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <input type="date" name="tanggal" value="{{ $tanggal->format('Y-m-d') }}" class="input w-auto" onchange="this.form.submit()">
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>No. Nota</th><th>Jam</th><th>Pembeli</th><th class="text-right">Item</th><th>Metode</th><th class="text-right">Total</th><th>Kasir</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($penjualans as $p)
                    <tr>
                        <td class="font-mono text-sm font-semibold">{{ $p->no_nota }}</td>
                        <td>{{ $p->tanggal->format('H:i') }}</td>
                        <td>{{ $p->pembeli_nama ?? '—' }}</td>
                        <td class="text-right">{{ $p->items_count }}</td>
                        <td>{{ \App\Models\PenjualanBebas::METODE[$p->metode] ?? $p->metode }}</td>
                        <td class="text-right font-semibold">{{ rp($p->total) }}</td>
                        <td class="text-sm">{{ $p->kasir?->name ?? '—' }}</td>
                        <td>
                            <x-badge :color="\App\Models\PenjualanBebas::STATUS[$p->status][1]">{{ \App\Models\PenjualanBebas::STATUS[$p->status][0] }}</x-badge>
                            @if($p->alasan_batal)<div class="mt-0.5 text-[11px] text-slate-500">{{ $p->alasan_batal }}</div>@endif
                        </td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('pos.struk', $p) }}" class="btn btn-ghost btn-sm" title="Struk"><x-icon name="printer" class="size-4" /></a>
                            @if($p->bolehDibatalkan())
                                <form method="POST" action="{{ route('pos.batal', $p) }}" class="inline" x-data
                                      @submit="const a = prompt('Alasan pembatalan {{ $p->no_nota }}:'); if (! a) { $event.preventDefault(); return } $el.querySelector('[name=alasan]').value = a">
                                    @csrf <input type="hidden" name="alasan">
                                    <button class="btn btn-ghost btn-sm text-rose-600" title="Batalkan"><x-icon name="x" class="size-4" /></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty icon="wallet" text="Belum ada penjualan pada tanggal ini." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @error('alasan')<p class="error px-4 pb-3">{{ $message }}</p>@enderror
        @if($penjualans->hasPages())<div class="border-t border-slate-100 p-4">{{ $penjualans->links() }}</div>@endif
    </div>
</x-layouts.app>
