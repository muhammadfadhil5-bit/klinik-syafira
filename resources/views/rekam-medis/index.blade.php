<x-layouts.app title="Rekam Medis">
    <x-page-header title="Rekam Medis Elektronik" subtitle="Cari pasien untuk membuka rekam medis lengkap dan resume medis." />
    <div class="card">
        <form class="flex flex-wrap items-end gap-3 border-b border-slate-100 p-4">
            <div class="min-w-64 flex-1"><label class="label">Pasien</label><input name="q" value="{{ request('q') }}" class="input" placeholder="Nama / No. RM / NIK / No. kartu" autofocus></div>
            <button class="btn btn-primary"><x-icon name="search" class="size-4" /> Cari</button>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>No. RM</th><th>Pasien</th><th>Penjamin</th><th>Kunjungan</th><th>Terakhir</th><th></th></tr></thead>
                <tbody>
                @forelse($pasiens as $p)
                    <tr>
                        <td class="font-mono font-semibold text-brand-700">{{ $p->no_rm }}</td>
                        <td><div class="font-semibold">{{ $p->nama }}</div><div class="text-xs text-slate-400">{{ $p->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ $p->umur }}</div>
                            @if($p->alergi_lengkap)<div class="mt-0.5 text-xs font-semibold text-rose-600">Alergi: {{ $p->alergi_lengkap }}</div>@endif</td>
                        <td class="text-sm">{{ $p->penjamin?->nama ?? '—' }}</td>
                        <td>{{ $p->jumlah_kunjungan }}×</td>
                        <td class="whitespace-nowrap text-sm">{{ $p->kunjungan_terakhir ? \Illuminate\Support\Carbon::parse($p->kunjungan_terakhir)->format('d/m/Y') : '—' }}</td>
                        <td class="text-right"><a href="{{ route('rekam-medis.pasien', $p) }}" class="btn btn-secondary btn-sm"><x-icon name="file" class="size-4" /> Buka RME</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="search" text="Pasien tidak ditemukan." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($pasiens->hasPages())<div class="border-t border-slate-100 p-4">{{ $pasiens->links() }}</div>@endif
    </div>
</x-layouts.app>
