<x-layouts.app title="Antrean">
    <x-page-header title="Manajemen Antrean" subtitle="Panggil pasien sesuai urutan di setiap poli.">
        <x-slot:actions>
            <a href="{{ route('antrean.layar') }}" target="_blank" class="btn btn-secondary"><x-icon name="monitor" class="size-4" /> Buka Layar TV</a>
            <a href="{{ request()->fullUrl() }}" class="btn btn-secondary"><x-icon name="refresh" class="size-4" /> Muat ulang</a>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-2 2xl:grid-cols-3">
        @forelse($polis as $poli)
            @php
                $current = $poli->kunjungans->whereIn('status', ['dipanggil', 'diperiksa'])->sortByDesc('dipanggil_at')->first();
                $waiting = $poli->kunjungans->where('status', 'menunggu');
            @endphp
            <div class="card flex flex-col overflow-hidden">
                <div class="flex items-center justify-between bg-{{ $poli->warna }}-50 px-5 py-4">
                    <div class="flex items-center gap-3">
                        <span class="grid size-10 place-items-center rounded-xl bg-{{ $poli->warna }}-500 text-lg font-black text-white">{{ $poli->kode }}</span>
                        <div><div class="font-bold text-slate-800">{{ $poli->nama }}</div><div class="text-xs text-slate-500">{{ $waiting->count() }} menunggu</div></div>
                    </div>
                    <form method="POST" action="{{ route('antrean.berikutnya', $poli) }}">@csrf
                        <button class="btn btn-primary btn-sm" @disabled($waiting->isEmpty())><x-icon name="megaphone" class="size-4" /> Panggil berikutnya</button>
                    </form>
                </div>
                <div class="border-b border-slate-100 px-5 py-4 text-center">
                    <div class="text-[11px] font-bold uppercase tracking-widest text-slate-400">Sedang dilayani</div>
                    @if($current)
                        <div class="mt-1 font-mono text-4xl font-black text-{{ $poli->warna }}-600">{{ $current->kode_antrian }}</div>
                        <div class="text-sm font-semibold text-slate-700">{{ $current->pasien->nama }}</div>
                        <x-skrining-penanda :skrining="$current->skrining" class="mt-1 justify-center" />
                        <div class="mt-1"><x-status :k="$current" /></div>
                    @else
                        <div class="mt-1 font-mono text-4xl font-black text-slate-200">—</div>
                    @endif
                </div>
                <div class="flex-1 divide-y divide-slate-100">
                    @forelse($poli->kunjungans->where('status', '!=', 'diperiksa') as $k)
                        <div class="flex items-center gap-3 px-5 py-2.5">
                            <span class="w-14 font-mono text-sm font-bold text-slate-700">{{ $k->kode_antrian }}</span>
                            <div class="min-w-0 flex-1"><div class="truncate text-sm font-medium">{{ $k->pasien->nama }}@if($k->sumber === 'mobile_jkn') <span title="Mobile JKN" class="text-emerald-600">📱</span>@endif</div><div class="text-xs text-slate-400">{{ $k->dokter->nama }}</div><x-skrining-penanda :skrining="$k->skrining" class="mt-1" />@if($k->pasien->perluDilengkapi())<a href="{{ route('pasien.show', $k->pasien) }}" class="mt-1 block"><x-badge color="amber">Data lama, perlu dilengkapi</x-badge></a>@endif</div>
                            @if($k->status === 'dipanggil')<x-status :k="$k" />@endif
                            <form method="POST" action="{{ route('antrean.panggil', $k) }}">@csrf
                                <button class="btn btn-ghost btn-sm" title="{{ $k->status === 'dipanggil' ? 'Panggil ulang' : 'Panggil' }}"><x-icon name="megaphone" class="size-4" /></button>
                            </form>
                            @if(auth()->user()->hasRole('perawat', 'dokter'))
                                <a href="{{ route('pemeriksaan.edit', $k) }}" class="btn btn-ghost btn-sm" title="Periksa"><x-icon name="stethoscope" class="size-4" /></a>
                            @endif
                        </div>
                    @empty
                        <p class="px-5 py-6 text-center text-sm text-slate-400">Antrean kosong.</p>
                    @endforelse
                </div>
            </div>
        @empty
            <x-empty text="Belum ada poli aktif." />
        @endforelse
    </div>
</x-layouts.app>
