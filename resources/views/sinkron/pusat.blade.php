@php
    $hibrid = $outlets->filter(fn ($r) => $r['outlet']->isHibrid());
    $hitung = fn (string $label) => $hibrid->filter(fn ($r) => $r['status'][0] === $label)->count();
@endphp
<x-layouts.app title="Status Sinkron">
    <x-page-header title="Status Sinkron Hibrid Cloud"
                   subtitle="Pantauan server lokal outlet hibrid. Online = kontak dalam {{ \App\Http\Controllers\SinkronStatusController::MENIT_ONLINE }} menit terakhir; outlet non-hibrid bekerja langsung di cloud." />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Outlet hibrid" :value="$hibrid->count().' / '.$outlets->count()" icon="database" color="brand" />
        <x-stat label="Online" :value="$hitung('Online')" icon="check" color="emerald" />
        <x-stat label="Terlambat / offline" :value="$hitung('Terlambat') + $hitung('Offline')" icon="alert" color="amber" sub="Cek internet / server lokal" />
        <x-stat label="Antrean dilaporkan" :value="number_format($hibrid->sum(fn ($r) => $r['outlet']->sinkron_tertunda ?? 0))" icon="clock" color="slate" sub="Data menunggu dikirim ke pusat" />
    </div>

    <div class="card mb-6 overflow-x-auto">
        <div class="card-head"><div class="card-title">Per outlet</div></div>
        <table class="table">
            <thead><tr><th>Outlet</th><th>Status</th><th>Kontak terakhir</th><th class="text-right">Antrean tertunda</th><th>Data terakhir diterima</th><th class="text-right">Gagal 24 jam</th><th></th></tr></thead>
            <tbody>
            @foreach($outlets as $r)
                @php($o = $r['outlet'])
                <tr>
                    <td><span class="font-mono font-bold text-brand-700">{{ $o->kode }}</span> {{ $o->nama }}</td>
                    <td><x-badge :color="$r['status'][1]">{{ $r['status'][0] }}</x-badge></td>
                    <td>{{ $o->isHibrid() && $o->sinkron_kontak_at ? $o->sinkron_kontak_at->diffForHumans() : '—' }}</td>
                    <td class="text-right">{{ $o->isHibrid() && $o->sinkron_tertunda !== null ? number_format($o->sinkron_tertunda) : '—' }}</td>
                    <td>{{ $o->isHibrid() && $o->sinkron_terima_at ? $o->sinkron_terima_at->translatedFormat('d M Y H:i') : '—' }}</td>
                    <td class="text-right">@if($r['gagal24'])<span class="font-semibold text-rose-600">{{ number_format($r['gagal24']) }}</span>@else — @endif</td>
                    <td class="text-right">@if(auth()->user()->role === 'admin')<a href="{{ route('outlet.edit', [$o, 'tab' => 'hibrid']) }}" class="btn btn-secondary btn-sm">Setelan</a>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="card overflow-x-auto">
        <div class="card-head"><div class="card-title">Riwayat terakhir</div></div>
        <table class="table">
            <thead><tr><th>Waktu</th><th>Outlet</th><th>Arah</th><th class="text-right">Jumlah</th><th class="text-right">Diterima</th><th class="text-right">Gagal</th><th>Keterangan</th></tr></thead>
            <tbody>
            @forelse($riwayat as $h)
                <tr>
                    <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($h->created_at)->translatedFormat('d M H:i:s') }}</td>
                    <td class="font-mono font-bold text-brand-700">{{ $h->kode }}</td>
                    <td><x-badge :color="$h->arah === 'pulih' ? 'violet' : 'sky'">{{ $h->arah === 'pulih' ? 'Pemulihan' : 'Kirim ke pusat' }}</x-badge></td>
                    <td class="text-right">{{ $h->jumlah ? number_format($h->jumlah) : '—' }}</td>
                    <td class="text-right">{{ $h->jumlah ? number_format($h->diterima) : '—' }}</td>
                    <td class="text-right">@if($h->gagal)<span class="font-semibold text-rose-600">{{ number_format($h->gagal) }}</span>@else — @endif</td>
                    <td class="max-w-md truncate text-xs text-slate-500" title="{{ $h->galat }}">{{ $h->galat }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty icon="refresh" text="Belum ada server lokal yang mengirim data." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
