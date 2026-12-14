<x-layouts.app title="Ringkasan Audit">
    <x-page-header title="Ringkasan Audit" subtitle="Pantauan owner lintas outlet — {{ $dari->translatedFormat('d M') }} s/d {{ $sampai->translatedFormat('d M Y') }}" />
    @include('audit._tab')
    @include('audit._filter')

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Pengecualian transaksi" :value="$ringkasan['total']['pengecualian']" icon="alert" color="amber" sub="Perlu ditinjau" />
        <x-stat label="Risiko tinggi" :value="$ringkasan['total']['risiko_tinggi']" icon="shield" color="rose" sub="Bobot 3" />
        <x-stat label="Login berhasil" :value="$ringkasan['total']['login']" icon="key" color="sky" />
        <x-stat label="Login gagal" :value="$ringkasan['total']['login_gagal']" icon="x" color="slate" />
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <div class="card overflow-x-auto">
            <div class="card-head"><div class="card-title">Per outlet</div></div>
            <table class="table">
                <thead><tr><th>Outlet</th><th class="text-right">Pendapatan</th><th class="text-right">Pengecualian</th><th class="text-right">Skor risiko</th><th class="text-right">Perubahan data</th></tr></thead>
                <tbody>
                @foreach($ringkasan['outlet'] as $o)
                    <tr><td><span class="font-mono font-bold text-brand-700">{{ $o['kode'] }}</span> {{ $o['nama'] }}</td>
                        <td class="text-right">{{ rp($o['pendapatan']) }}</td><td class="text-right">{{ $o['pengecualian'] }}</td>
                        <td class="text-right"><x-badge :color="$o['risiko'] >= 10 ? 'rose' : ($o['risiko'] >= 4 ? 'amber' : 'emerald')">{{ $o['risiko'] }}</x-badge></td>
                        <td class="text-right">{{ number_format($o['perubahan']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card overflow-x-auto">
            <div class="card-head"><div class="card-title">Petugas dengan skor risiko tertinggi</div></div>
            <table class="table">
                <thead><tr><th>Petugas</th><th class="text-right">Kasus</th><th class="text-right">Skor</th><th>Jenis terbanyak</th></tr></thead>
                <tbody>
                @forelse($ringkasan['petugas']->take(10) as $p)
                    <tr><td class="font-semibold">{{ $p['nama'] }}</td><td class="text-right">{{ $p['jumlah'] }}</td>
                        <td class="text-right"><x-badge :color="$p['risiko'] >= 6 ? 'rose' : 'amber'">{{ $p['risiko'] }}</x-badge></td><td class="text-xs text-slate-500">{{ $p['jenis'] }}</td></tr>
                @empty
                    <tr><td colspan="4"><x-empty icon="shield" text="Tidak ada pengecualian pada periode ini." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="card overflow-x-auto">
            <div class="card-head"><div class="card-title">Pengecualian risiko tinggi terbaru</div><a href="{{ route('audit.pengecualian', request()->only(['dari', 'sampai', 'outlet_id']) + ['bobot' => 3]) }}" class="text-xs font-semibold text-brand-700 hover:underline">Lihat semua</a></div>
            <table class="table">
                <tbody>
                @forelse($teratas as $x)
                    <tr><td class="whitespace-nowrap text-xs text-slate-500">{{ $x['tanggal']->format('d/m H:i') }}<div>{{ $x['outlet'] }}</div></td>
                        <td><div class="font-semibold">{{ $x['jenis'] }}</div><div class="text-xs text-slate-500">{{ $x['uraian'] }} · {{ $x['referensi'] }}</div></td>
                        <td class="text-xs">{{ $x['petugas'] }}</td></tr>
                @empty
                    <tr><td><x-empty icon="shield" text="Tidak ada pengecualian risiko tinggi." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="card overflow-x-auto">
            <div class="card-head"><div class="card-title">Kepatuhan RME terendah</div><a href="{{ route('audit.kepatuhan', request()->only(['dari', 'sampai', 'outlet_id'])) }}" class="text-xs font-semibold text-brand-700 hover:underline">Detail</a></div>
            <table class="table">
                <thead><tr><th>Dokter</th><th class="text-right">Kunjungan</th><th class="text-right">Skor</th></tr></thead>
                <tbody>
                @forelse($kepatuhan as $k)
                    <tr><td class="font-semibold">{{ $k['dokter'] }}</td><td class="text-right">{{ $k['kunjungan'] }}</td>
                        <td class="text-right"><x-badge :color="$k['skor'] >= 90 ? 'emerald' : ($k['skor'] >= 70 ? 'amber' : 'rose')">{{ $k['skor'] }}%</x-badge></td></tr>
                @empty
                    <tr><td colspan="3"><x-empty icon="clipboard" text="Belum ada kunjungan selesai." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
