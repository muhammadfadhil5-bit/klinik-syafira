<x-layouts.app title="Jasa Medis">
    <x-page-header title="Jasa Medis Dokter" subtitle="Bagi hasil konsultasi & tindakan rawat jalan yang sudah dibayar, serta visite & tindakan rawat inap yang sudah dilunasi. Persentase default diatur di Data Master → Dokter; fee per tindakan lewat tombol Fee tindakan." />
    <x-erp.filter :dari="$dari" :sampai="$sampai" :konsolidasi="false" />
    <div class="card overflow-x-auto"><table class="table">
        <thead>
            <tr><th rowspan="2">Dokter</th><th colspan="4" class="text-center">Rawat jalan</th><th colspan="2" class="text-center">Rawat inap</th><th rowspan="2" class="text-right">Jasa medis</th></tr>
            <tr><th class="text-right">Pasien</th><th class="text-right">Omzet konsul</th><th class="text-right">Jasa konsul</th><th class="text-right">Jasa tindakan</th><th class="text-right">Omzet visite & tindakan</th><th class="text-right">Jasa</th></tr>
        </thead>
        <tbody>
        @forelse($rows as $d)
            <tr><td class="font-semibold">{{ $d->nama }}<div class="text-xs font-normal text-slate-400">{{ $d->spesialis }} · konsul {{ (float) $d->jasa_konsul_persen }}% · tindakan {{ (float) $d->jasa_tindakan_persen }}%@if($d->fee_khusus) · {{ $d->fee_khusus }} fee khusus @endif</div></td>
                <td class="text-right">{{ $d->jml }}</td><td class="text-right">{{ rp($d->omzet_konsul) }}</td><td class="text-right">{{ rp($d->jasa_konsul) }}</td>
                <td class="text-right">{{ rp($d->jasa_tindakan) }}<div class="text-xs text-slate-400">dari {{ rp($d->omzet_tindakan) }}</div></td>
                <td class="text-right">{{ rp($d->omzet_ranap) }}@if($d->jml_visite)<div class="text-xs text-slate-400">{{ (float) $d->jml_visite }} visite</div>@endif</td><td class="text-right">{{ rp($d->jasa_ranap) }}</td>
                <td class="text-right font-bold">{{ rp($d->jasa) }}</td></tr>
        @empty
            <tr><td colspan="8"><x-empty icon="stethoscope" text="Tidak ada layanan terbayar pada periode ini." /></td></tr>
        @endforelse
        </tbody>
        <tfoot><tr class="border-t-2 border-slate-200 font-bold"><td class="px-4 py-3">Total</td><td class="px-4 py-3 text-right">{{ $rows->sum('jml') }}</td><td class="px-4 py-3 text-right">{{ rp($rows->sum('omzet_konsul')) }}</td>
            <td class="px-4 py-3 text-right">{{ rp($rows->sum('jasa_konsul')) }}</td><td class="px-4 py-3 text-right">{{ rp($rows->sum('jasa_tindakan')) }}</td>
            <td class="px-4 py-3 text-right">{{ rp($rows->sum('omzet_ranap')) }}</td><td class="px-4 py-3 text-right">{{ rp($rows->sum('jasa_ranap')) }}</td><td class="px-4 py-3 text-right">{{ rp($rows->sum('jasa')) }}</td></tr></tfoot>
    </table></div>
</x-layouts.app>
