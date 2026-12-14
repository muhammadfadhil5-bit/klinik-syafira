<x-layouts.app title="Pengecualian Transaksi">
    <x-page-header title="Pengecualian Transaksi" subtitle="Transaksi yang menyimpang dari kebiasaan dan perlu ditinjau owner. Bobot 3 = risiko tinggi." />
    @include('audit._tab')
    @component('audit._filter', compact('dari', 'sampai', 'outlets'))
        <div><label class="label">Jenis</label><select name="jenis" class="input w-auto"><option value="">Semua</option>@foreach($jenisList as $j)<option @selected(request('jenis') === $j)>{{ $j }}</option>@endforeach</select></div>
        <div><label class="label">Bobot</label><select name="bobot" class="input w-auto"><option value="">Semua</option>@foreach([3 => 'Tinggi', 2 => 'Sedang', 1 => 'Rendah'] as $b => $l)<option value="{{ $b }}" @selected(request('bobot') == $b)>{{ $l }}</option>@endforeach</select></div>
    @endcomponent
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Outlet</th><th>Jenis</th><th>Uraian</th><th>Referensi</th><th>Petugas</th><th class="text-right">Nilai</th></tr></thead>
            <tbody>
            @forelse($daftar as $x)
                <tr>
                    <td class="whitespace-nowrap text-xs">{{ $x['tanggal']->format('d/m/Y H:i') }}</td>
                    <td class="font-mono text-xs font-bold">{{ $x['outlet'] }}</td>
                    <td><x-badge :color="[3 => 'rose', 2 => 'amber', 1 => 'slate'][$x['bobot']]">{{ $x['jenis'] }}</x-badge></td>
                    <td class="text-sm">{{ $x['uraian'] }}</td>
                    <td class="text-xs text-slate-500">{{ $x['referensi'] }}</td>
                    <td class="text-sm">{{ $x['petugas'] }}</td>
                    <td class="text-right">{{ $x['nilai'] !== null ? rp($x['nilai']) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty icon="shield" text="Tidak ada pengecualian pada periode ini." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">Aturan: diskon ≥ {{ \App\Services\AuditOwner::DISKON_PERSEN }}% subtotal, jasa konsul &lt; 50% tarif dokter, pembayaran di luar jam operasional outlet, revisi transaksi, kunjungan batal setelah dipanggil, selisih kurang stok opname, penghapusan data penting, dan ≥ 5 login gagal per IP per hari.</p>
</x-layouts.app>
