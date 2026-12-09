<x-layouts.app :title="'Transfer '.$transfer->no_transfer">
    <x-page-header :title="'Transfer '.$transfer->no_transfer" :subtitle="'Outlet '.$transfer->outletAsal->kode.' ('.$transfer->outletAsal->nama.') → Outlet '.$transfer->outletTujuan->kode.' ('.$transfer->outletTujuan->nama.')'">
        <x-slot:actions><a href="{{ route('erp.inventory.transfer.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
        <div class="card overflow-x-auto">
            <div class="card-head">
                <div class="card-title">Daftar barang</div>
                <x-badge :color="\App\Models\TransferStok::STATUS[$transfer->status][1]">{{ \App\Models\TransferStok::STATUS[$transfer->status][0] }}</x-badge>
            </div>
            <table class="table">
                <thead><tr><th>SKU / Obat</th><th class="text-right">Qty</th><th class="text-right">HPP Satuan</th><th class="text-right">Subtotal</th><th>ED</th></tr></thead>
                <tbody>
                @foreach($transfer->items as $it)
                    <tr>
                        <td><div class="font-semibold text-slate-800">{{ $it->nama_obat }}</div><div class="font-mono text-xs text-slate-400">{{ $it->kode_obat }}</div></td>
                        <td class="text-right">{{ $it->qty }} {{ $it->satuan }}</td>
                        <td class="text-right">{{ rp($it->harga_beli) }}</td>
                        <td class="text-right font-semibold">{{ rp($it->subtotal) }}</td>
                        <td class="text-xs text-slate-500">{{ $it->expired_at?->translatedFormat('d M Y') ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr class="font-extrabold"><td colspan="3" class="px-4 py-3 text-right">Total Nilai</td><td class="px-4 py-3 text-right">{{ rp($transfer->totalNilai()) }}</td><td></td></tr></tfoot>
            </table>
        </div>

        <div class="space-y-4">
            <div class="card card-body space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">Tanggal kirim</span><span>{{ $transfer->tanggal->translatedFormat('d M Y') }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Pengirim</span><span>{{ $transfer->pengirim?->name ?? '—' }}</span></div>
                @if($transfer->diterima_at)
                    <div class="flex justify-between"><span class="text-slate-500">Diterima</span><span>{{ $transfer->diterima_at->translatedFormat('d M Y H:i') }} · {{ $transfer->penerima?->name }}</span></div>
                @endif
                @if($transfer->catatan)<div class="border-t border-slate-100 pt-2 text-slate-600">{{ $transfer->catatan }}</div>@endif
            </div>

            @if($transfer->status === 'dikirim' && auth()->user()->hasRole('inventory', 'apoteker'))
                @if($outletAktif->id === $transfer->outlet_tujuan_id || auth()->user()->role === 'admin')
                    <form method="POST" action="{{ route('erp.inventory.transfer.terima', $transfer) }}" onsubmit="return confirm('Terima barang transfer? Stok outlet tujuan akan bertambah.')">
                        @csrf
                        <button class="btn btn-primary w-full py-3"><x-icon name="check" class="size-4" /> Terima di Outlet {{ $transfer->outletTujuan->kode }}</button>
                    </form>
                @else
                    <p class="rounded-xl bg-sky-50 px-3 py-2 text-xs text-sky-800">Pindah ke <b>Outlet {{ $transfer->outletTujuan->kode }}</b> di topbar untuk mengonfirmasi penerimaan barang.</p>
                @endif

                @if($outletAktif->id === $transfer->outlet_asal_id || auth()->user()->role === 'admin')
                    <form method="POST" action="{{ route('erp.inventory.transfer.batal', $transfer) }}" onsubmit="return confirm('Batalkan transfer? Stok akan dikembalikan ke outlet asal.')">
                        @csrf
                        <button class="btn btn-ghost w-full text-rose-600"><x-icon name="x" class="size-4" /> Batalkan Transfer</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</x-layouts.app>
