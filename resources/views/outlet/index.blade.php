<x-layouts.app title="Outlet">
    <x-page-header title="Outlet Klinik" :subtitle="'Seluruh outlet di bawah '.$organisasi->nama.' — satu server cloud, data terpisah per outlet.'">
        <x-slot:actions>
            <a href="{{ route('organisasi') }}" class="btn btn-secondary"><x-icon name="building" class="size-4" /> Organisasi</a>
            <a href="{{ route('outlet.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Outlet</a>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach($outlets as $o)
            <div @class(['card flex flex-col', 'ring-2 ring-brand-400' => $o->id === $outletAktif->id, 'opacity-70' => ! $o->is_active])>
                <div class="card-body flex-1">
                    <div class="flex items-start gap-3">
                        <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 font-mono text-xl font-black text-white">{{ $o->kode }}</span>
                        <div class="min-w-0">
                            <div class="truncate text-lg font-bold text-slate-800">{{ $o->nama }}</div>
                            <div class="mt-1 flex flex-wrap gap-1.5">
                                <x-badge :color="$o->jenis_klinik === 'utama' ? 'violet' : 'brand'">{{ $o->profilLayanan() }}</x-badge>
                                <x-badge :color="$o->rawat_inap ? 'amber' : 'sky'">{{ $o->layananLabel() }}</x-badge>
                                @unless($o->is_active)<x-badge>Nonaktif</x-badge>@endunless
                                @if($o->id === $outletAktif->id)<x-badge color="emerald">Sedang dibuka</x-badge>@endif
                            </div>
                        </div>
                    </div>
                    <p class="mt-3 text-sm text-slate-500">{{ $o->alamat ?: 'Alamat belum diisi' }}</p>
                    <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-slate-50 py-2"><dt class="text-[11px] text-slate-500">Pasien</dt><dd class="font-bold text-slate-800">{{ number_format($statistik['pasien'][$o->id] ?? 0, 0, ',', '.') }}</dd></div>
                        <div class="rounded-xl bg-slate-50 py-2"><dt class="text-[11px] text-slate-500">Kunjungan hari ini</dt><dd class="font-bold text-slate-800">{{ $statistik['kunjungan'][$o->id] ?? 0 }}</dd></div>
                        <div class="rounded-xl bg-slate-50 py-2"><dt class="text-[11px] text-slate-500">Petugas</dt><dd class="font-bold text-slate-800">{{ $o->users_count }}</dd></div>
                    </dl>
                    <div class="mt-3 flex flex-wrap gap-1.5 text-[11px]">
                        @foreach(['bpjs' => 'PCare', 'jkn' => 'Mobile JKN', 'satusehat' => 'SATUSEHAT'] as $m => $l)
                            <span @class(['rounded-md px-2 py-0.5 font-semibold', 'bg-emerald-50 text-emerald-700' => $o->modul($m), 'bg-slate-100 text-slate-400 line-through' => ! $o->modul($m)])>{{ $l }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="flex gap-2 border-t border-slate-100 px-5 py-3">
                    <a href="{{ route('outlet.edit', $o) }}" class="btn btn-secondary btn-sm flex-1 justify-center"><x-icon name="settings" class="size-4" /> Setelan</a>
                    @if($o->is_active && $o->id !== $outletAktif->id)
                        <form method="POST" action="{{ route('outlet.pilih') }}" class="flex-1">@csrf<input type="hidden" name="outlet_id" value="{{ $o->id }}">
                            <button class="btn btn-primary btn-sm w-full justify-center"><x-icon name="chevron-right" class="size-4" /> Buka outlet</button></form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</x-layouts.app>
