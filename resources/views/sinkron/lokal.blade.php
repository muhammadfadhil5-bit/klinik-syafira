<x-layouts.app title="Status Sinkron">
    <x-page-header :title="'Status Sinkron — Server Lokal Outlet '.$outlet->kode"
                   :subtitle="'Terhubung ke pusat: '.(config('klinik.pusat_url') ?: 'belum diatur (KLINIK_PUSAT_URL)').'. Pengiriman otomatis tiap menit, penarikan master tiap 5 menit.'">
        @if(auth()->user()->role === 'admin')
            <x-slot:actions>
                <form method="POST" action="{{ route('sinkron.tarik') }}">@csrf<button class="btn btn-secondary"><x-icon name="download" class="size-4" /> Tarik master sekarang</button></form>
                <form method="POST" action="{{ route('sinkron.kirim') }}">@csrf<button class="btn btn-primary"><x-icon name="refresh" class="size-4" /> Kirim sekarang</button></form>
            </x-slot:actions>
        @endif
    </x-page-header>

    @unless($outlet->isHibrid())
        <div class="mb-6 flex gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
            <x-icon name="alert" class="mt-0.5 size-5 shrink-0" />
            <div>Hibrid cloud outlet {{ $outlet->kode }} belum aktif. Aktifkan di setelan outlet (tab Hibrid Cloud) di server pusat, lalu tarik master agar setelan turun ke server ini.</div>
        </div>
    @endunless

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Menunggu dikirim" :value="number_format($tertunda)" icon="clock" :color="$tertunda ? 'amber' : 'emerald'" sub="Aman tersimpan di server ini" />
        <x-stat label="Terkirim hari ini" :value="number_format($terkirimHariIni)" icon="check" color="emerald" />
        <x-stat label="Belum berhasil" :value="number_format($gagal->count())" icon="alert" :color="$gagal->isNotEmpty() ? 'rose' : 'slate'" sub="Dicoba ulang otomatis" />
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <div class="card overflow-x-auto">
            <div class="card-head"><div class="card-title">Data belum berhasil dikirim</div></div>
            <table class="table">
                <thead><tr><th>Data</th><th class="text-right">Percobaan</th><th>Keterangan</th></tr></thead>
                <tbody>
                @forelse($gagal as $a)
                    <tr>
                        <td><div class="font-semibold">{{ $a->tabel }}</div><div class="font-mono text-[11px] text-slate-400">{{ $a->uuid }}</div></td>
                        <td class="text-right">{{ $a->percobaan }}</td>
                        <td class="text-xs text-slate-600">{{ $a->galat }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3"><x-empty icon="check" text="Tidak ada data yang gagal dikirim." /></td></tr>
                @endforelse
                </tbody>
            </table>
            @if($perTabel->isNotEmpty())
                <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Antrean per tabel:
                    @foreach($perTabel as $t => $n)<span class="ml-2 whitespace-nowrap"><b>{{ $t }}</b> {{ number_format($n) }}</span>@endforeach</div>
            @endif
        </div>

        <div class="card overflow-x-auto">
            <div class="card-head"><div class="card-title">Penarikan dari pusat</div></div>
            <table class="table">
                <thead><tr><th>Tabel</th><th>Terakhir</th><th class="text-right">Diterapkan</th><th class="text-right">Dilewati</th></tr></thead>
                <tbody>
                @forelse($kursor as $k)
                    <tr>
                        <td>{{ str_starts_with($k->tabel, 'pulih:') ? substr($k->tabel, 6).' (pemulihan)' : $k->tabel }}</td>
                        <td class="whitespace-nowrap">{{ $k->ditarik_at ? \Illuminate\Support\Carbon::parse($k->ditarik_at)->diffForHumans() : '—' }}</td>
                        <td class="text-right">{{ number_format($k->diterapkan) }}</td>
                        <td class="text-right">@if($k->dilewati)<span class="font-semibold text-rose-600" title="{{ $k->galat }}">{{ number_format($k->dilewati) }}</span>@else — @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-empty icon="download" text="Belum pernah menarik data dari pusat. Jalankan php artisan klinik:tarik-master." /></td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Server rusak / baru dipasang? Jalankan <code>php artisan klinik:pulihkan</code> untuk menarik data master dan seluruh data transaksi outlet {{ $outlet->kode }} dari pusat.</div>
        </div>
    </div>
</x-layouts.app>
