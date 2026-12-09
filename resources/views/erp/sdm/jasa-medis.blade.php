<x-layouts.app title="Jasa Medis">
    <x-page-header title="Jasa Medis Dokter" subtitle="Bagi hasil dari tarif konsultasi & tindakan pada kunjungan yang sudah dibayar. Persentase diatur di Data Master → Dokter." />
    <x-erp.filter :dari="$dari" :sampai="$sampai" :konsolidasi="false" />
    <div class="card overflow-x-auto"><table class="table">
        <thead><tr><th>Dokter</th><th class="text-right">Pasien</th><th class="text-right">Omzet konsul</th><th class="text-right">% konsul</th><th class="text-right">Omzet tindakan</th><th class="text-right">% tindakan</th><th class="text-right">Jasa medis</th></tr></thead>
        <tbody>
        @forelse($rows as $d)
            <tr><td class="font-semibold">{{ $d->nama }}<div class="text-xs font-normal text-slate-400">{{ $d->spesialis }}</div></td>
                <td class="text-right">{{ $d->jml }}</td><td class="text-right">{{ rp($d->omzet_konsul) }}</td><td class="text-right">{{ (float) $d->jasa_konsul_persen }}%</td>
                <td class="text-right">{{ rp($d->omzet_tindakan) }}</td><td class="text-right">{{ (float) $d->jasa_tindakan_persen }}%</td><td class="text-right font-bold">{{ rp($d->jasa) }}</td></tr>
        @empty
            <tr><td colspan="7"><x-empty icon="stethoscope" text="Tidak ada kunjungan terbayar pada periode ini." /></td></tr>
        @endforelse
        </tbody>
        <tfoot><tr class="border-t-2 border-slate-200 font-bold"><td class="px-4 py-3">Total</td><td class="px-4 py-3 text-right">{{ $rows->sum('jml') }}</td><td class="px-4 py-3 text-right">{{ rp($rows->sum('omzet_konsul')) }}</td><td></td>
            <td class="px-4 py-3 text-right">{{ rp($rows->sum('omzet_tindakan')) }}</td><td></td><td class="px-4 py-3 text-right">{{ rp($rows->sum('jasa')) }}</td></tr></tfoot>
    </table></div>
</x-layouts.app>
