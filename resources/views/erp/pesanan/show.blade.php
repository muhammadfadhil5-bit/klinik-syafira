<x-layouts.app :title="'Pesanan '.$pesanan->no_pesanan">
    @php
        $u = auth()->user();
        $diApotek = $outletAktif->id === $pesanan->outlet_pemasok_id;
        $diPemesan = $outletAktif->id === $pesanan->outlet_pemesan_id;
    @endphp
    <x-page-header :title="'Pesanan '.$pesanan->no_pesanan" :subtitle="'Outlet '.$pesanan->pemesan->kode.' ('.$pesanan->pemesan->nama.') → '.$pesanan->pemasok->nama">
        <x-slot:actions><a href="{{ route('erp.pesanan.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a></x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
        <form method="POST" action="{{ route('erp.pesanan.kirim', $pesanan) }}" id="form-kirim" class="card overflow-x-auto"
              onsubmit="return confirm('Kirim barang ke Outlet {{ $pesanan->pemesan->kode }}? Stok apotek berkurang dan transfer stok dibuat.')">
            @csrf
            <div class="card-head">
                <div class="card-title">Daftar obat</div>
                <x-badge :color="\App\Models\PesananInternal::STATUS[$pesanan->status][1]">{{ \App\Models\PesananInternal::STATUS[$pesanan->status][0] }}</x-badge>
            </div>
            <table class="table">
                <thead><tr><th>Obat</th><th class="text-right">Diminta</th><th class="text-right">Stok apotek</th><th class="text-right">Harga satuan</th><th class="text-right">{{ $pesanan->status === 'disetujui' && $diApotek ? 'Qty kirim' : 'Dikirim' }}</th></tr></thead>
                <tbody>
                @foreach($pesanan->items as $it)
                    @php $harga = $pesanan->hargaInternal((float) $it->obatPemasok?->harga_beli); @endphp
                    <tr>
                        <td><div class="font-semibold text-slate-800">{{ $it->nama_obat }}</div><div class="font-mono text-xs text-slate-400">{{ $it->kode_obat }}</div></td>
                        <td class="text-right">{{ $it->qty_minta }} {{ $it->satuan }}</td>
                        <td @class(['text-right', 'font-semibold text-rose-600' => ($it->obatPemasok?->stok ?? 0) < $it->qty_minta])>{{ $it->obatPemasok?->stok ?? 0 }}</td>
                        <td class="text-right">{{ rp($harga) }}</td>
                        <td class="text-right">
                            @if($pesanan->status === 'disetujui' && $diApotek && $u->hasRole('inventory', 'apoteker'))
                                <input type="number" name="items[{{ $it->id }}]" min="0" max="{{ $it->qty_minta }}" value="{{ old('items.'.$it->id, min($it->qty_minta, max(0, (int) ($it->obatPemasok?->stok ?? 0)))) }}" class="input w-24 py-1 text-right">
                            @else
                                {{ $it->qty_kirim !== null ? $it->qty_kirim.' '.$it->satuan : '—' }}
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr class="font-extrabold"><td colspan="4" class="px-4 py-3 text-right">Estimasi nilai</td><td class="px-4 py-3 text-right">{{ rp($pesanan->estimasiTotal()) }}</td></tr></tfoot>
            </table>
            @error('items')<p class="error px-4 pb-3">{{ $message }}</p>@enderror
        </form>

        <div class="space-y-4">
            <div class="card card-body space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">Tanggal</span><span>{{ $pesanan->tanggal->translatedFormat('d M Y') }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Diajukan oleh</span><span>{{ $pesanan->user?->name ?? '—' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Markup apotek</span><span>{{ rtrim(rtrim(number_format((float) $pesanan->markup_persen, 2, ',', '.'), '0'), ',') }}%</span></div>
                @if($pesanan->disetujui_at)
                    <div class="flex justify-between"><span class="text-slate-500">{{ $pesanan->status === 'ditolak' ? 'Ditolak' : 'Disetujui' }}</span><span>{{ $pesanan->disetujui_at->translatedFormat('d M Y H:i') }} · {{ $pesanan->penyetuju?->name }}</span></div>
                @endif
                @if($pesanan->transfer)
                    <div class="flex justify-between"><span class="text-slate-500">Transfer stok</span><a href="{{ route('erp.inventory.transfer.show', $pesanan->transfer) }}" class="font-mono font-semibold text-brand-700 hover:underline">{{ $pesanan->transfer->no_transfer }}</a></div>
                @endif
                @if($pesanan->catatan)<div class="border-t border-slate-100 pt-2 text-slate-600">{{ $pesanan->catatan }}</div>@endif
                @if($pesanan->alasan_tolak)<div class="rounded-lg bg-rose-50 px-3 py-2 text-rose-700">Alasan ditolak: {{ $pesanan->alasan_tolak }}</div>@endif
            </div>

            @error('status')<p class="rounded-xl bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ $message }}</p>@enderror

            @if($pesanan->status === 'diajukan' && $u->hasRole('manajer'))
                <div class="card card-body space-y-3">
                    <div class="font-bold text-slate-800">Persetujuan manajemen pusat</div>
                    <form method="POST" action="{{ route('erp.pesanan.setujui', $pesanan) }}" class="space-y-3">
                        @csrf
                        <x-field name="markup_persen" label="Markup harga apotek (%)" type="number" min="0" max="100" step="0.01" :value="(float) $pesanan->markup_persen"
                                 hint="Harga ke klinik = HPP apotek + markup. Bawaan dari setelan outlet apotek." />
                        <button class="btn btn-primary w-full"><x-icon name="check" class="size-4" /> Setujui Pesanan</button>
                    </form>
                    <form method="POST" action="{{ route('erp.pesanan.tolak', $pesanan) }}" class="space-y-2 border-t border-slate-100 pt-3">
                        @csrf
                        <x-field name="alasan_tolak" label="Alasan penolakan" placeholder="mis. Stok apotek diprioritaskan untuk outlet lain" />
                        <button class="btn btn-ghost w-full text-rose-600"><x-icon name="x" class="size-4" /> Tolak</button>
                    </form>
                </div>
            @elseif($pesanan->status === 'diajukan')
                <p class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">Menunggu persetujuan manajemen pusat (peran Manajer / Owner).</p>
            @endif

            @if($pesanan->status === 'disetujui')
                @if($diApotek && $u->hasRole('inventory', 'apoteker'))
                    <button form="form-kirim" class="btn btn-primary w-full py-3"><x-icon name="check" class="size-4" /> Kirim ke Outlet {{ $pesanan->pemesan->kode }}</button>
                @else
                    <p class="rounded-xl bg-sky-50 px-3 py-2 text-xs text-sky-800">Disetujui pusat. Apoteker / gudang <b>{{ $pesanan->pemasok->nama }}</b> mengirim barang dari outlet apotek.</p>
                @endif
            @endif

            @if($pesanan->status === 'dikirim' && $pesanan->transfer)
                <a href="{{ route('erp.inventory.transfer.show', $pesanan->transfer) }}" class="btn {{ $diPemesan ? 'btn-primary' : 'btn-secondary' }} w-full py-3">
                    <x-icon name="box" class="size-4" /> {{ $diPemesan ? 'Terima Barang' : 'Lihat Transfer' }} {{ $pesanan->transfer->no_transfer }}
                </a>
            @endif

            @if(in_array($pesanan->status, ['diajukan', 'disetujui'], true) && ($diPemesan || $u->hasRole('manajer')) && $u->hasRole('inventory', 'purchasing', 'apoteker', 'manajer'))
                <form method="POST" action="{{ route('erp.pesanan.batal', $pesanan) }}" onsubmit="return confirm('Batalkan pesanan ini?')">
                    @csrf
                    <button class="btn btn-ghost w-full text-rose-600"><x-icon name="x" class="size-4" /> Batalkan Pesanan</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.app>
