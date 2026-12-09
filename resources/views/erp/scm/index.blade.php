<x-layouts.app title="Rantai Pasok (SCM)">
    <x-page-header title="Analitik Rantai Pasok (SCM)" subtitle="Monitoring alur pengadaan end-to-end, perencanaan stok & Reorder Point (30 hari), dan evaluasi kinerja supplier.">
        <x-slot:actions>
            @if(auth()->user()->hasRole('inventory', 'purchasing', 'apoteker'))
                <a href="{{ route('erp.pr.create', ['saran' => 1]) }}" class="btn btn-secondary"><x-icon name="clipboard" class="size-4" /> PR dari Stok Menipis</a>
            @endif
            @if(auth()->user()->hasRole('purchasing', 'apoteker'))
                <a href="{{ route('erp.pembelian.create', ['saran' => 1]) }}" class="btn btn-primary"><x-icon name="file" class="size-4" /> PO dari Stok Menipis</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    {{-- Pipeline Rantai Pasok --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <x-stat label="PR menunggu" :value="$pipeline['pr_menunggu']" icon="clock" color="amber" :href="route('erp.pr.index', ['status' => 'diajukan'])" />
        <x-stat label="PR siap PO" :value="$pipeline['pr_siap_po']" icon="check" color="sky" :href="route('erp.pr.index', ['status' => 'disetujui'])" />
        <x-stat label="PO pengiriman" :value="$pipeline['po_aktif']" icon="file" color="brand" :sub="rp($pipeline['po_nilai'])" :href="route('erp.pembelian.index', ['status' => 'dipesan'])" />
        <x-stat label="Transfer berjalan" :value="$pipeline['transfer_aktif']" icon="refresh" color="violet" :href="route('erp.inventory.transfer.index')" />
        <x-stat label="Perlu pesan" :value="$pipeline['perlu_pesan']" icon="alert" color="rose" :href="route('erp.scm.index', ['filter' => 'perlu'])" />
        <x-stat label="ED ≤ 90 hari" :value="$pipeline['mendekati_ed']" icon="calendar" color="amber" :href="route('erp.inventory.index')" />
    </div>

    {{-- Alur End-to-End --}}
    <div class="card mb-6 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-semibold text-slate-600">
            <a href="{{ route('erp.pr.index') }}" class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 hover:bg-brand-50 hover:text-brand-700">
                <span class="grid size-5 place-items-center rounded-full bg-brand-600 text-[11px] text-white">1</span> Permintaan Beli (PR)
            </a>
            <x-icon name="chevron-right" class="hidden size-4 text-slate-300 sm:block" />
            <a href="{{ route('erp.pembelian.index') }}" class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 hover:bg-brand-50 hover:text-brand-700">
                <span class="grid size-5 place-items-center rounded-full bg-brand-600 text-[11px] text-white">2</span> Pembelian (PO)
            </a>
            <x-icon name="chevron-right" class="hidden size-4 text-slate-300 sm:block" />
            <a href="{{ route('erp.inventory.index') }}" class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 hover:bg-brand-50 hover:text-brand-700">
                <span class="grid size-5 place-items-center rounded-full bg-brand-600 text-[11px] text-white">3</span> Inventory & Opname
            </a>
            <x-icon name="chevron-right" class="hidden size-4 text-slate-300 sm:block" />
            <a href="{{ route('erp.inventory.transfer.index') }}" class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 hover:bg-brand-50 hover:text-brand-700">
                <span class="grid size-5 place-items-center rounded-full bg-brand-600 text-[11px] text-white">4</span> Transfer Antar-Outlet
            </a>
            <x-icon name="chevron-right" class="hidden size-4 text-slate-300 sm:block" />
            <a href="{{ route('erp.retur.index') }}" class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 hover:bg-brand-50 hover:text-brand-700">
                <span class="grid size-5 place-items-center rounded-full bg-brand-600 text-[11px] text-white">5</span> Retur & Supplier
            </a>
        </div>
    </div>

    {{-- Perencanaan Kebutuhan & Reorder Point --}}
    <div class="card mb-6 overflow-x-auto">
        <div class="card-head flex-wrap gap-3">
            <div>
                <div class="card-title">Perencanaan Kebutuhan & Reorder Point (ROP)</div>
                <div class="text-xs text-slate-500">Dihitung dari konsumsi keluar 30 hari terakhir · rata-rata lead time supplier {{ $avgLeadTime }} hari + safety stock 3 hari.</div>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('erp.scm.index') }}" @class(['btn btn-sm', $filterStatus !== 'perlu' ? 'btn-primary' : 'btn-secondary'])>Semua SKU</a>
                <a href="{{ route('erp.scm.index', ['filter' => 'perlu']) }}" @class(['btn btn-sm', $filterStatus === 'perlu' ? 'btn-primary' : 'btn-secondary'])>Perlu Pesan / Kritis ({{ $pipeline['perlu_pesan'] }})</a>
            </div>
        </div>
        <table class="table">
            <thead>
                <tr>
                    <th>SKU / Obat</th>
                    <th class="text-right">Stok</th>
                    <th class="text-right">Pakai 30 hr</th>
                    <th class="text-right">Est. Habis (DoS)</th>
                    <th class="text-right">ROP</th>
                    <th class="text-right">On Order</th>
                    <th class="text-right">Saran Pesan</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            @forelse($perencanaan as $row)
                <tr>
                    <td>
                        <div class="font-semibold">{{ $row['obat']->nama }}</div>
                        <div class="font-mono text-xs text-slate-400">{{ $row['obat']->kode }} · min {{ $row['obat']->stok_minimal }} {{ $row['obat']->satuan }}</div>
                    </td>
                    <td class="text-right font-semibold">{{ $row['obat']->stok }} {{ $row['obat']->satuan }}</td>
                    <td class="text-right">
                        <div>{{ $row['keluar_30'] }}</div>
                        <div class="text-xs text-slate-400">{{ number_format($row['avg_harian'], 2) }}/hr</div>
                    </td>
                    <td class="text-right">
                        @if($row['dos'] !== null)
                            <span @class(['font-semibold', 'text-rose-600' => $row['dos'] <= $avgLeadTime, 'text-amber-700' => $row['dos'] > $avgLeadTime && $row['dos'] <= 14])>{{ $row['dos'] }} hari</span>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="text-right">{{ $row['rop'] }}</td>
                    <td class="text-right">
                        @if($row['on_order'] > 0)
                            <x-badge color="sky">+{{ $row['on_order'] }}</x-badge>
                        @else
                            <span class="text-slate-400">0</span>
                        @endif
                    </td>
                    <td class="text-right font-bold {{ $row['saran'] > 0 ? 'text-brand-700' : 'text-slate-400' }}">
                        {{ $row['saran'] > 0 ? $row['saran'].' '.$row['obat']->satuan : '—' }}
                    </td>
                    <td><x-badge :color="$row['warna']">{{ $row['status'] }}</x-badge></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty icon="check" text="Tidak ada SKU yang perlu dipesan saat ini." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    {{-- Evaluasi Kinerja Supplier --}}
    <div class="card overflow-x-auto">
        <div class="card-head">
            <div>
                <div class="card-title">Evaluasi Kinerja Supplier</div>
                <div class="text-xs text-slate-500">Perbandingan lead time pengiriman aktual vs target, volume PO diterima, retur, dan sisa hutang.</div>
            </div>
            <a href="{{ route('erp.supplier.index') }}" class="btn btn-ghost btn-sm">Kelola Supplier</a>
        </div>
        <table class="table">
            <thead>
                <tr>
                    <th>Supplier</th>
                    <th class="text-right">Target Lead Time</th>
                    <th class="text-right">Aktual Rata-rata</th>
                    <th>Ketepatan</th>
                    <th class="text-right">PO Diterima</th>
                    <th class="text-right">Total Belanja</th>
                    <th class="text-right">Retur</th>
                    <th class="text-right">Sisa Hutang</th>
                </tr>
            </thead>
            <tbody>
            @forelse($kinerjaSupplier as $k)
                <tr @class(['opacity-60' => ! $k['supplier']->is_active])>
                    <td>
                        <div class="font-semibold">{{ $k['supplier']->nama }}</div>
                        <div class="font-mono text-xs text-slate-400">{{ $k['supplier']->kode }} · termin {{ $k['supplier']->termin_hari }} hr</div>
                    </td>
                    <td class="text-right">{{ $k['supplier']->lead_time_hari }} hari</td>
                    <td class="text-right font-semibold">{{ $k['avg_lead'] !== null ? number_format($k['avg_lead'], 1).' hari' : '—' }}</td>
                    <td>
                        @if($k['tepat_waktu'] === true)
                            <x-badge color="emerald">Tepat Waktu</x-badge>
                        @elseif($k['tepat_waktu'] === false)
                            <x-badge color="rose">Terlambat</x-badge>
                        @else
                            <x-badge color="slate">Belum Ada PO</x-badge>
                        @endif
                    </td>
                    <td class="text-right">{{ $k['jml_po'] }} PO</td>
                    <td class="text-right font-semibold">{{ rp($k['total_beli']) }}</td>
                    <td class="text-right">
                        @if($k['jml_retur'] > 0)
                            <span class="font-semibold text-rose-600">{{ rp($k['total_retur']) }}</span>
                            <div class="text-xs text-slate-400">{{ $k['jml_retur'] }} dok</div>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="text-right font-semibold {{ $k['sisa_hutang'] > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ rp($k['sisa_hutang']) }}</td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty icon="building" text="Belum ada supplier terdaftar." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
