<x-layouts.app title="Rawat Inap">
    <x-page-header title="Rawat Inap" :subtitle="\App\Models\Outlet::aktif()->layananLabel()">
        <x-slot:actions>
            @if(auth()->user()->hasRole('admin_outlet'))<a href="{{ route('rawat-inap.ruang') }}" class="btn btn-secondary"><x-icon name="settings" class="size-4" /> Ruang & Bed</a>@endif
            @if(auth()->user()->hasRole('pendaftaran', 'perawat', 'dokter'))<a href="{{ route('rawat-inap.create') }}" class="btn btn-primary"><x-icon name="user-plus" class="size-4" /> Admisi Pasien</a>@endif
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="Pasien dirawat" :value="$ringkas['terisi']" icon="users" color="sky" />
        <x-stat label="Bed kosong" :value="$ringkas['kosong']" icon="check" color="emerald" />
        <x-stat label="Dibersihkan" :value="$ringkas['dibersihkan']" icon="refresh" color="amber" />
        <x-stat label="BOR hari ini" :value="$ringkas['bor'].'%'" icon="chart" color="violet" sub="Bed occupancy rate" />
        <x-stat label="Menunggu pelunasan" :value="$ringkas['menunggu_bayar']" icon="wallet" color="rose" :href="route('rawat-inap.index', ['tab' => 'pulang'])" />
    </div>

    {{-- Peta tempat tidur --}}
    <div class="card mb-6">
        <div class="card-head"><div class="card-title">Peta tempat tidur</div>
            <div class="flex flex-wrap gap-2 text-xs">@foreach(\App\Models\Bed::STATUS as [$l, $c])<x-badge :color="$c">{{ $l }}</x-badge>@endforeach</div></div>
        <div class="card-body space-y-5">
            @forelse($ruangs as $r)
                <div>
                    <div class="mb-2 flex items-baseline gap-2"><span class="font-bold text-slate-800">{{ $r->nama }}</span><span class="text-xs text-slate-500">{{ $r->kelasLabel() }} · {{ rp($r->tarif_harian) }}/hari</span></div>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach($r->beds as $b)
                            @php $ri = $b->rawatInapAktif; $warna = ['kosong' => 'ring-emerald-200 bg-emerald-50/60', 'terisi' => 'ring-rose-200 bg-white', 'dibersihkan' => 'ring-amber-200 bg-amber-50/60', 'rusak' => 'ring-slate-200 bg-slate-100'][$b->status]; @endphp
                            <div class="rounded-xl p-3 ring-1 {{ $warna }}">
                                <div class="flex items-center justify-between"><span class="font-mono text-sm font-bold">{{ $b->kode }}</span><x-badge :color="\App\Models\Bed::STATUS[$b->status][1]">{{ \App\Models\Bed::STATUS[$b->status][0] }}</x-badge></div>
                                @if($ri)
                                    <a href="{{ route('rawat-inap.show', $ri) }}" class="mt-2 block hover:text-brand-700">
                                        <div class="truncate font-semibold">{{ $ri->pasien->nama }}</div>
                                        <div class="text-xs text-slate-500">{{ $ri->dokter->nama }} · hari ke-{{ $ri->lamaRawat() }}</div></a>
                                @elseif(auth()->user()->hasRole('pendaftaran', 'perawat', 'dokter'))
                                    <div class="mt-2 flex gap-1">
                                        @if($b->status === 'kosong')<a href="{{ route('rawat-inap.create', ['bed_id' => $b->id]) }}" class="btn btn-ghost btn-sm">Admisi</a>@endif
                                        @foreach(['kosong' => 'Siap', 'dibersihkan' => 'Bersihkan', 'rusak' => 'Rusak'] as $st => $lb)
                                            @if($st !== $b->status)
                                                <form method="POST" action="{{ route('rawat-inap.bed', $b) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $st }}"><button class="btn btn-ghost btn-sm text-xs">{{ $lb }}</button></form>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <x-empty icon="layers" text="Belum ada ruang rawat inap. Administrator dapat menambahkan di menu Ruang & Bed." />
            @endforelse
        </div>
    </div>

    <div class="card">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            @foreach(['dirawat' => 'Sedang dirawat', 'pulang' => 'Menunggu pelunasan', 'selesai' => 'Selesai'] as $k => $l)
                <a href="{{ route('rawat-inap.index', ['tab' => $k]) }}" @class(['btn btn-sm', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k])>{{ $l }}</a>
            @endforeach
            <form class="ml-auto"><input type="hidden" name="tab" value="{{ $tab }}"><input name="q" value="{{ request('q') }}" class="input" placeholder="Cari pasien…"></form>
        </div>
        @php $tampilSs = \App\Models\Outlet::aktif()->modul('satusehat'); @endphp
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>No. RI / Pasien</th><th>Bed</th><th>DPJP</th><th>Penjamin</th><th>Masuk</th><th class="text-right">Lama</th><th>Status</th>@if($tampilSs)<th>SATUSEHAT</th>@endif<th></th></tr></thead>
            <tbody>
            @forelse($daftar as $ri)
                @php [$ssLbl, $ssClr] = \App\Services\SatuSehat\SatuSehatRawatInap::STATUS[$ri->ss_status ?? 'belum'] ?? [$ri->ss_status ?? 'belum', 'slate']; @endphp
                <tr><td><div class="font-semibold">{{ $ri->pasien->nama }}</div><div class="font-mono text-xs text-slate-400">{{ $ri->no_ranap }} · {{ $ri->pasien->no_rm }}</div></td>
                    <td>{{ $ri->bed?->label() ?? '—' }}</td><td>{{ $ri->dokter->nama }}</td><td>{{ $ri->penjamin->nama }}</td>
                    <td>{{ $ri->masuk_at->translatedFormat('d M H:i') }}</td><td class="text-right">{{ $ri->lamaRawat() }} hr</td>
                    <td><x-badge :color="\App\Models\RawatInap::STATUS[$ri->status][1]">{{ \App\Models\RawatInap::STATUS[$ri->status][0] }}</x-badge></td>
                    @if($tampilSs)<td><x-badge :color="$ssClr">{{ $ssLbl }}</x-badge></td>@endif
                    <td class="text-right"><a href="{{ route('rawat-inap.show', $ri) }}" class="btn btn-secondary btn-sm">Buka</a></td></tr>
            @empty
                <tr><td colspan="{{ $tampilSs ? 9 : 8 }}"><x-empty icon="users" text="Tidak ada data." /></td></tr>
            @endforelse
            </tbody></table></div>
    </div>
</x-layouts.app>
