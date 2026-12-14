<x-layouts.app title="Kepatuhan Rekam Medis">
    <x-page-header title="Kepatuhan Rekam Medis" subtitle="Kelengkapan RME per dokter pada kunjungan yang sudah diperiksa — indikator mutu akreditasi." />
    @include('audit._tab')
    @include('audit._filter')
    @php $warna = fn ($n) => $n >= 90 ? 'emerald' : ($n >= 70 ? 'amber' : 'rose'); @endphp
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Dokter</th><th class="text-right">Kunjungan</th><th class="text-right">SOAP lengkap</th><th class="text-right">Tanda vital</th><th class="text-right">Diagnosa</th><th class="text-right">Asesmen awal</th><th class="text-right">Difinalisasi</th><th class="text-right">Belum final &gt;24 jam</th><th class="text-right">Addendum</th><th class="text-right">Skor</th></tr></thead>
            <tbody>
            @forelse($kepatuhan as $k)
                <tr>
                    <td class="font-semibold">{{ $k['dokter'] }}</td><td class="text-right">{{ $k['kunjungan'] }}</td>
                    @foreach(['soap', 'tanda_vital', 'diagnosa', 'asesmen', 'final'] as $f)<td class="text-right"><x-badge :color="$warna($k[$f])">{{ $k[$f] }}%</x-badge></td>@endforeach
                    <td class="text-right">{{ $k['belum_final_24j'] }}</td><td class="text-right">{{ $k['addendum'] }}</td>
                    <td class="text-right font-bold">{{ $k['skor'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="10"><x-empty icon="clipboard" text="Belum ada kunjungan selesai pada periode ini." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="card mt-6 overflow-x-auto">
        <div class="card-head"><div class="card-title">Akses rekam medis oleh non-klinisi</div><span class="text-xs text-slate-500">Petugas selain dokter/perawat yang membuka/mencetak RME</span></div>
        <table class="table">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Peran</th><th>Pasien</th><th>Aksi</th><th>IP</th></tr></thead>
            <tbody>
            @forelse($akses as $a)
                <tr><td class="text-xs">{{ $a->created_at->format('d/m/Y H:i') }}</td><td>{{ $a->user?->name }}</td><td class="text-xs">{{ $a->user?->roleLabel() }}</td>
                    <td>{{ $a->pasien?->nama }} <span class="font-mono text-xs text-slate-400">{{ $a->pasien?->no_rm }}</span></td><td class="text-xs">{{ $a->aksi }}</td><td class="font-mono text-xs">{{ $a->ip }}</td></tr>
            @empty
                <tr><td colspan="6"><x-empty icon="shield" text="Tidak ada akses tidak lazim." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
