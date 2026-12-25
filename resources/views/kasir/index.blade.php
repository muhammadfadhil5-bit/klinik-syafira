<x-layouts.app title="Kasir">
    @php $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.'); @endphp
    <x-page-header title="Kasir" subtitle="Pembayaran pasien yang telah selesai diperiksa." />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Diterima hari ini" :value="$rp($ringkasan->sum('nominal'))" icon="wallet" color="emerald" :sub="$ringkasan->sum('jml').' transaksi'" />
        @foreach($ringkasan->sortByDesc('nominal')->take(3) as $r)
            <x-stat :label="\App\Models\Pembayaran::METODE[$r->metode] ?? $r->metode" :value="$rp($r->nominal)" icon="file" color="sky" :sub="$r->jml.' transaksi'" />
        @endforeach
    </div>

    <div class="card">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <div class="flex gap-1 rounded-xl bg-slate-100 p-1">
                @foreach(['belum' => 'Belum bayar', 'lunas' => 'Sudah bayar'] as $t => $l)
                    <a href="{{ request()->fullUrlWithQuery(['tab' => $t]) }}" @class(['rounded-lg px-4 py-1.5 text-sm font-semibold', 'bg-white text-slate-800 shadow-sm' => $tab === $t, 'text-slate-500' => $tab !== $t])>{{ $l }}</a>
                @endforeach
            </div>
            <form class="ml-auto"><input type="hidden" name="tab" value="{{ $tab }}"><input type="date" name="tanggal" value="{{ $tanggal->format('Y-m-d') }}" class="input w-auto py-1.5" onchange="this.form.submit()"></form>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Pasien</th><th>Poli / Dokter</th><th>Penjamin</th><th>{{ $tab === 'lunas' ? 'Invoice' : 'Selesai periksa' }}</th><th class="text-right">{{ $tab === 'lunas' ? 'Dibayar' : '' }}</th><th></th></tr></thead>
                <tbody>
                @forelse($kunjungans as $k)
                    <tr>
                        <td><div class="font-semibold text-slate-800">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }} · {{ $k->kode_antrian }}</div></td>
                        <td><div>{{ $k->poli->nama }}</div><div class="text-xs text-slate-400">{{ $k->dokter->nama }}</div></td>
                        <td><x-badge :color="$k->penjamin->jenis === 'umum' ? 'slate' : 'emerald'">{{ $k->penjamin->nama }}</x-badge></td>
                        <td class="text-sm">{{ $tab === 'lunas' ? $k->pembayaran->no_invoice : $k->selesai_periksa_at?->format('H:i') }}</td>
                        <td class="text-right font-semibold">{{ $tab === 'lunas' ? $rp($k->pembayaran->total - $k->pembayaran->ditanggung_penjamin) : '' }}</td>
                        <td class="text-right">
                            @if($tab === 'lunas')
                                <div class="flex justify-end gap-1.5">
                                    @include('kasir.surat', ['k' => $k, 'ringkas' => true])
                                    <a href="{{ route('kasir.revisi', $k->pembayaran) }}" class="btn btn-ghost btn-sm"><x-icon name="edit" class="size-4" /> Revisi</a>
                                    <a href="{{ route('kasir.invoice', $k->pembayaran) }}" class="btn btn-secondary btn-sm"><x-icon name="printer" class="size-4" /> Invoice</a>
                                </div>
                            @else
                                <a href="{{ route('kasir.show', $k) }}" class="btn btn-primary btn-sm"><x-icon name="wallet" class="size-4" /> Proses bayar</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="wallet" :text="$tab === 'lunas' ? 'Belum ada transaksi.' : 'Tidak ada tagihan menunggu.'" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
