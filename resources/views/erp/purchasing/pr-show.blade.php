<x-layouts.app :title="'PR '.$pr->no_pr">
    <x-page-header :title="'PR '.$pr->no_pr" :subtitle="'Diajukan '.$pr->tanggal->translatedFormat('d F Y').($pr->dibutuhkan_tgl ? ' · Dibutuhkan '.$pr->dibutuhkan_tgl->translatedFormat('d M Y') : '')">
        <x-slot:actions>
            @if($pr->status === 'disetujui' && auth()->user()->hasRole('purchasing', 'apoteker'))
                <a href="{{ route('erp.pembelian.create', ['pr_id' => $pr->id]) }}" class="btn btn-primary"><x-icon name="file" class="size-4" /> Buat PO dari PR ini</a>
            @endif
            <a href="{{ route('erp.pr.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
        <div class="card overflow-x-auto">
            <div class="card-head">
                <div class="card-title">Daftar Kebutuhan Item</div>
                <x-badge :color="\App\Models\PermintaanBeli::STATUS[$pr->status][1]">
                    {{ \App\Models\PermintaanBeli::STATUS[$pr->status][0] }}
                </x-badge>
            </div>
            <table class="table">
                <thead>
                    <tr>
                        <th>Obat / BHP</th>
                        <th class="text-right">Stok Kini</th>
                        <th class="text-right">Qty Diminta</th>
                        <th class="text-right">Estimasi Harga</th>
                        <th class="text-right">Subtotal</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($pr->items as $it)
                    <tr>
                        <td>
                            <div class="font-semibold">{{ $it->obat->nama }}</div>
                            <div class="font-mono text-xs text-slate-400">{{ $it->obat->kode }}</div>
                        </td>
                        <td class="text-right">{{ $it->obat->stok }} {{ $it->obat->satuan }}</td>
                        <td class="text-right font-semibold">{{ $it->qty }} {{ $it->obat->satuan }}</td>
                        <td class="text-right">{{ rp($it->estimasi_harga) }}</td>
                        <td class="text-right font-semibold">{{ rp((float) $it->qty * (float) $it->estimasi_harga) }}</td>
                        <td class="text-slate-600">{{ $it->catatan ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-extrabold">
                        <td colspan="4" class="px-4 py-3 text-right">Estimasi Total</td>
                        <td class="px-4 py-3 text-right">{{ rp($pr->estimasiTotal()) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="card-body space-y-2 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Prioritas</span>
                        <x-badge :color="\App\Models\PermintaanBeli::PRIORITAS[$pr->prioritas][1] ?? 'slate'">
                            {{ \App\Models\PermintaanBeli::PRIORITAS[$pr->prioritas][0] ?? $pr->prioritas }}
                        </x-badge>
                    </div>
                    <div class="flex justify-between"><span class="text-slate-500">Pemohon</span><span>{{ $pr->user?->name ?? '—' }}</span></div>
                    @if($pr->penyetuju)
                        <div class="flex justify-between"><span class="text-slate-500">Diproses oleh</span><span>{{ $pr->penyetuju->name }}</span></div>
                    @endif
                    @if($pr->disetujui_at)
                        <div class="flex justify-between"><span class="text-slate-500">Waktu proses</span><span>{{ $pr->disetujui_at->translatedFormat('d M Y H:i') }}</span></div>
                    @endif
                    @if($pr->pembelian)
                        <div class="border-t border-slate-100 pt-2">
                            <div class="text-xs text-slate-500">Dikonversi menjadi PO</div>
                            <a href="{{ route('erp.pembelian.show', $pr->pembelian) }}" class="mt-0.5 inline-block font-mono font-semibold text-brand-700 hover:underline">
                                {{ $pr->pembelian->no_po }}
                            </a>
                            <div class="text-xs text-slate-500">{{ $pr->pembelian->supplier?->nama }}</div>
                        </div>
                    @endif
                    @if($pr->catatan)
                        <div class="border-t border-slate-100 pt-2 text-slate-600">{{ $pr->catatan }}</div>
                    @endif
                    @if($pr->alasan_tolak)
                        <div class="rounded-xl bg-rose-50 px-3 py-2 text-xs text-rose-700">
                            <b>Alasan ditolak:</b> {{ $pr->alasan_tolak }}
                        </div>
                    @endif
                </div>
            </div>

            @if($pr->status === 'diajukan' && auth()->user()->hasRole('purchasing', 'manajer'))
                <div class="card">
                    <div class="card-head"><div class="card-title">Persetujuan PR</div></div>
                    <div class="card-body space-y-4">
                        <form method="POST" action="{{ route('erp.pr.setujui', $pr) }}" onsubmit="return confirm('Setujui permintaan pembelian ini?')">
                            @csrf
                            <button class="btn btn-primary w-full justify-center"><x-icon name="check" class="size-4" /> Setujui PR</button>
                        </form>
                        <form method="POST" action="{{ route('erp.pr.tolak', $pr) }}" class="space-y-3 border-t border-slate-100 pt-4">
                            @csrf
                            <x-field name="alasan_tolak" label="Alasan penolakan" required placeholder="mis. Stok outlet lain masih mencukupi" />
                            <button class="btn btn-secondary w-full justify-center text-rose-600"><x-icon name="x" class="size-4" /> Tolak PR</button>
                        </form>
                    </div>
                </div>
            @endif

            @if($pr->status === 'disetujui' && auth()->user()->hasRole('purchasing', 'apoteker'))
                <div class="card border-sky-200 bg-sky-50/50">
                    <div class="card-body space-y-3 text-sm">
                        <div class="font-semibold text-sky-900">PR siap diproses menjadi Purchase Order</div>
                        <p class="text-xs text-sky-800">Semua item dan estimasi harga akan terisi otomatis pada formulir PO baru.</p>
                        <a href="{{ route('erp.pembelian.create', ['pr_id' => $pr->id]) }}" class="btn btn-primary w-full justify-center"><x-icon name="file" class="size-4" /> Buat PO dari PR ini</a>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
