@php $judul = \App\Models\OrderPenunjang::JENIS[$jenis]; @endphp
<x-layouts.app :title="$judul">
    <x-page-header :title="$judul" subtitle="Order pemeriksaan dari dokter, input hasil, validasi & cetak." />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Diminta hari ini" :value="(int) ($ringkas['diminta'] ?? 0)" icon="clipboard" color="amber" />
        <x-stat label="Sedang diproses" :value="(int) ($ringkas['diproses'] ?? 0)" icon="activity" color="sky" />
        <x-stat label="Selesai hari ini" :value="(int) ($ringkas['selesai'] ?? 0)" icon="check" color="emerald" />
        <x-stat label="Dibatalkan" :value="(int) ($ringkas['batal'] ?? 0)" icon="x" color="slate" />
    </div>

    <div class="card">
        <form class="flex flex-wrap items-end gap-3 border-b border-slate-100 p-4">
            <div><label class="label">Status</label>
                <select name="status" class="input" onchange="this.form.submit()">
                    <option value="aktif" @selected($status === 'aktif')>Antrean aktif</option>
                    @foreach(\App\Models\OrderPenunjang::STATUS as $k => [$l])<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach
                    <option value="semua" @selected($status === 'semua')>Semua</option>
                </select></div>
            @if($status !== 'aktif')<div><label class="label">Tanggal</label><input type="date" name="tanggal" value="{{ $tanggal->format('Y-m-d') }}" class="input"></div>@endif
            <div class="min-w-48 flex-1"><label class="label">Cari</label><input name="q" value="{{ request('q') }}" class="input" placeholder="No. order / nama / No. RM"></div>
            <button class="btn btn-primary">Tampilkan</button>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Order</th><th>Pasien</th><th>Pemeriksaan</th><th>Dokter</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($orders as $o)
                    @php [$sl, $sc] = \App\Models\OrderPenunjang::STATUS[$o->status]; $k = $o->kunjungan; @endphp
                    <tr>
                        <td class="whitespace-nowrap"><div class="font-mono text-xs font-semibold">{{ $o->no_order }}</div><div class="text-xs text-slate-400">{{ $o->created_at->format('d/m H:i') }}</div>
                            @if($o->cito)<x-badge color="rose" class="mt-1">CITO</x-badge>@endif</td>
                        <td><div class="font-semibold">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }} · {{ $k->pasien->umur }} · {{ $k->penjamin->nama }}</div></td>
                        <td class="max-w-xs text-sm">{{ $o->items->map(fn ($i) => $i->tindakan->nama)->implode(', ') }}
                            @if($o->catatan_klinis)<div class="truncate text-xs text-slate-500">Klinis: {{ $o->catatan_klinis }}</div>@endif</td>
                        <td class="text-sm">{{ $o->dokter?->nama }}<div class="text-xs text-slate-400">{{ $k->poli->nama }}</div></td>
                        <td><x-badge :color="$sc">{{ $sl }}</x-badge></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                @if($o->status === 'selesai')<a href="{{ route('penunjang.cetak', [$jenis, $o]) }}" target="_blank" class="btn btn-ghost btn-sm" title="Cetak hasil"><x-icon name="printer" class="size-4" /></a>@endif
                                <a href="{{ route('penunjang.show', [$jenis, $o]) }}" class="btn btn-secondary btn-sm">{{ in_array($o->status, ['diminta', 'diproses']) ? 'Input hasil' : 'Lihat' }}</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="clipboard" text="Tidak ada order {{ strtolower($judul) }}." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($orders->hasPages())<div class="border-t border-slate-100 p-4">{{ $orders->links() }}</div>@endif
    </div>
</x-layouts.app>
