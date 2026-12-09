<x-layouts.app title="Laporan Pemakaian Obat">
    <x-page-header title="Laporan Pemakaian Obat" :subtitle="$dari->translatedFormat('d M Y').' – '.$sampai->translatedFormat('d M Y').' · berdasarkan resep yang diserahkan'" />
    <x-laporan-filter :dari="$dari" :sampai="$sampai" jenis="obat" />
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th class="w-12">#</th><th>Kode</th><th>Nama Obat</th><th class="text-right">Jumlah Keluar</th><th class="text-right">Nilai Penjualan</th></tr></thead>
            <tbody>
            @forelse($rows as $i => $r)
                <tr>
                    <td class="font-bold text-slate-400">{{ $i + 1 }}</td>
                    <td class="font-mono text-xs">{{ $r->kode }}</td>
                    <td class="font-semibold">{{ $r->nama }}</td>
                    <td class="text-right">{{ number_format($r->qty) }} {{ $r->satuan }}</td>
                    <td class="text-right">Rp {{ number_format($r->nilai, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty icon="pill" text="Belum ada obat keluar pada periode ini." /></td></tr>
            @endforelse
            </tbody>
            @if($rows->isNotEmpty())
                <tfoot><tr class="font-bold"><td colspan="4" class="px-4 py-3 text-right">Total</td><td class="px-4 py-3 text-right">Rp {{ number_format($rows->sum('nilai'), 0, ',', '.') }}</td></tr></tfoot>
            @endif
        </table>
    </div>
</x-layouts.app>
