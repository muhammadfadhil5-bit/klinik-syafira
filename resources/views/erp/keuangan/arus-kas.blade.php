<x-layouts.app title="Arus Kas">
    <x-page-header title="Arus Kas" :subtitle="$label.' · kas & bank'" />
    <x-erp.filter :dari="$dari" :sampai="$sampai" :label="$label" />
    <div class="card mx-auto max-w-3xl"><div class="card-body">
        <table class="w-full text-sm">
            <tr class="font-semibold"><td class="py-2">Saldo kas & bank awal ({{ $dari->translatedFormat('d M Y') }})</td><td></td><td class="py-2 text-right">{{ rp($ak['awal']) }}</td></tr>
            <tr class="text-xs uppercase text-slate-500"><td class="pt-4">Sumber transaksi</td><td class="pt-4 text-right">Masuk</td><td class="pt-4 text-right">Keluar</td></tr>
            @forelse($ak['per_sumber'] as $r)
                <tr class="border-t border-slate-100"><td class="py-1.5">{{ \App\Models\Jurnal::SUMBER[$r->sumber] ?? $r->sumber }}</td>
                    <td class="py-1.5 text-right text-emerald-700">{{ rp($r->masuk) }}</td><td class="py-1.5 text-right text-rose-600">{{ rp($r->keluar) }}</td></tr>
            @empty
                <tr><td colspan="3" class="py-3 text-center text-slate-400">Tidak ada pergerakan kas.</td></tr>
            @endforelse
            <tr class="border-t border-slate-300 font-semibold"><td class="py-2">Kenaikan (penurunan) kas bersih</td><td class="py-2 text-right" colspan="2">{{ rp($ak['per_sumber']->sum('masuk') - $ak['per_sumber']->sum('keluar')) }}</td></tr>
            <tr class="border-t-2 border-slate-800 font-extrabold"><td class="py-2">Saldo kas & bank akhir ({{ $sampai->translatedFormat('d M Y') }})</td><td></td><td class="py-2 text-right">{{ rp($ak['akhir']) }}</td></tr>
        </table>
    </div></div>
</x-layouts.app>
