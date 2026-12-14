<x-layouts.app :title="'Fee Tindakan — '.$dokter->nama">
    <x-page-header :title="'Fee Tindakan — '.$dokter->nama" subtitle="Jasa medis per tindakan untuk dokter ini">
        <x-slot:actions><a href="{{ route('master.index', 'dokter') }}" class="btn btn-secondary">Kembali</a></x-slot:actions>
    </x-page-header>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="card p-4">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Default konsul</div>
            <div class="mt-1 text-xl font-black text-slate-800">{{ (float) $dokter->jasa_konsul_persen }}%</div>
            <div class="text-xs text-slate-500">dari tarif konsultasi</div>
        </div>
        <div class="card p-4">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Default tindakan</div>
            <div class="mt-1 text-xl font-black text-slate-800">{{ (float) $dokter->jasa_tindakan_persen }}%</div>
            <div class="text-xs text-slate-500">untuk tindakan tanpa fee khusus</div>
        </div>
        <div class="card p-4">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Fee khusus</div>
            <div class="mt-1 text-xl font-black text-slate-800">{{ $jumlahFee }}</div>
            <div class="text-xs text-slate-500">tindakan diatur tersendiri</div>
        </div>
    </div>

    <div class="card">
        <form class="border-b border-slate-100 p-4"><div class="relative max-w-sm"><x-icon name="search" class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" /><input name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Cari kode / nama tindakan…"></div></form>

        <form method="POST" action="{{ route('fee-dokter.simpan', $dokter) }}">
            @csrf @method('PUT')
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Kode</th><th>Tindakan</th><th class="text-right">Tarif umum</th><th class="w-44">Jenis fee</th><th class="w-40">Nilai</th><th class="text-right">Fee / tindakan</th></tr></thead>
                    <tbody>
                    @forelse($tindakans as $t)
                        @php $fee = $fees[$t->id] ?? null; @endphp
                        <tr x-data="{ jenis: @js(old("fee.$t->id.jenis", $fee?->jenis ?? 'persen')), nilai: @js(old("fee.$t->id.nilai", $fee ? (float) $fee->nilai : '')), tarif: {{ (float) $t->tarif }}, def: {{ (float) $dokter->jasa_tindakan_persen }} }">
                            <td class="font-mono text-xs">{{ $t->kode }}</td>
                            <td>{{ $t->nama }}</td>
                            <td class="text-right">{{ rp($t->tarif) }}</td>
                            <td>
                                <select name="fee[{{ $t->id }}][jenis]" x-model="jenis" class="input py-1.5">
                                    @foreach(\App\Models\FeeDokterTindakan::JENIS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                                </select>
                            </td>
                            <td>
                                <input type="number" min="0" step="any" name="fee[{{ $t->id }}][nilai]" x-model="nilai" class="input py-1.5" :placeholder="'Default ' + def + '%'">
                                @error("fee.$t->id.nilai")<p class="error">{{ $message }}</p>@enderror
                            </td>
                            <td class="text-right" :class="nilai === '' || nilai === null ? 'text-slate-400' : 'font-semibold'"
                                x-text="rupiah(nilai === '' || nilai === null ? tarif * def / 100 : (jenis === 'nominal' ? +nilai : tarif * nilai / 100))"></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between gap-3 border-t border-slate-100 p-4">
                <p class="hint">Persen dihitung dari tarif yang ditagihkan ke pasien (sesuai kelompok tarif). Kosongkan nilai agar memakai default dokter.</p>
                <button class="btn btn-primary">Simpan halaman ini</button>
            </div>
        </form>
        @if($tindakans->hasPages())<div class="border-t border-slate-100 p-4">{{ $tindakans->links() }}</div>@endif
    </div>
</x-layouts.app>
