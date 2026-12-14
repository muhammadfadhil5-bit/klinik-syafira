<x-layouts.app :title="'Penggajian '.$g->periodeLabel()">
    <x-page-header :title="'Penggajian '.$g->periodeLabel()" :subtitle="$g->status === 'dibayar' ? 'Dibayar '.$g->tanggal_bayar->translatedFormat('d F Y').' dari '.strtoupper($g->akun) : 'Draft — periksa dan koreksi jasa medis / PPh 21 bila perlu.'">
        <x-slot:actions>
            @if($g->status === 'draft')
                <form method="POST" action="{{ route('erp.sdm.penggajian.hapus', $g) }}" onsubmit="return confirm('Hapus draft?')">@csrf @method('DELETE')<button class="btn btn-ghost text-rose-600"><x-icon name="trash" class="size-4" /> Hapus draft</button></form>
            @endif
            <button onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</button>
            <a href="{{ route('erp.sdm.penggajian') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Kembali</a>
        </x-slot:actions>
    </x-page-header>
    <form method="POST" action="{{ route('erp.sdm.penggajian.koreksi', $g) }}" class="card overflow-x-auto">@csrf @method('PUT')
        <table class="table">
            <thead><tr><th>Pegawai</th><th class="text-right">Gaji pokok</th><th class="text-right">Tunjangan</th><th class="text-right">Jasa medis</th><th class="text-right">BPJS</th><th class="text-right">PPh 21</th><th class="text-right">Diterima</th></tr></thead>
            <tbody>
            @foreach($g->items as $i)
                <tr><td class="font-semibold">{{ $i->pegawai->nama }}<div class="text-xs font-normal text-slate-400">{{ $i->pegawai->jabatan }} · {{ $i->pegawai->rekening }}</div></td>
                    <td class="text-right">{{ rp($i->gaji_pokok) }}</td><td class="text-right">{{ rp($i->tunjangan) }}</td>
                    @if($g->status === 'draft')
                        <td class="text-right"><input type="number" step="0.01" min="0" name="items[{{ $i->id }}][jasa_medis]" value="{{ old('items.'.$i->id.'.jasa_medis', (float) $i->jasa_medis) }}" class="input w-32 text-right">@error('items.'.$i->id.'.jasa_medis')<p class="error">{{ $message }}</p>@enderror</td>
                        <td class="text-right">{{ rp($i->potongan_bpjs) }}</td>
                        <td class="text-right"><input type="number" step="0.01" min="0" name="items[{{ $i->id }}][pph21]" value="{{ old('items.'.$i->id.'.pph21', (float) $i->pph21) }}" class="input w-28 text-right">@error('items.'.$i->id.'.pph21')<p class="error">{{ $message }}</p>@enderror</td>
                    @else
                        <td class="text-right">{{ rp($i->jasa_medis) }}</td><td class="text-right">{{ rp($i->potongan_bpjs) }}</td><td class="text-right">{{ rp($i->pph21) }}</td>
                    @endif
                    <td class="text-right font-bold">{{ rp($i->netto) }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr class="border-t-2 border-slate-200 font-bold"><td class="px-4 py-3">Total</td><td class="px-4 py-3 text-right">{{ rp($g->items->sum('gaji_pokok')) }}</td><td class="px-4 py-3 text-right">{{ rp($g->items->sum('tunjangan')) }}</td>
                <td class="px-4 py-3 text-right">{{ rp($g->items->sum('jasa_medis')) }}</td><td class="px-4 py-3 text-right">{{ rp($g->items->sum('potongan_bpjs')) }}</td><td class="px-4 py-3 text-right">{{ rp($g->items->sum('pph21')) }}</td>
                <td class="px-4 py-3 text-right">{{ rp($g->total_netto) }}</td></tr></tfoot>
        </table>
        @if($g->status === 'draft')<div class="flex justify-end border-t border-slate-100 px-5 py-3"><button class="btn btn-secondary">Simpan koreksi</button></div>@endif
    </form>
    @if($g->status === 'draft')
        <form method="POST" action="{{ route('erp.sdm.penggajian.bayar', $g) }}" class="card mt-6 flex flex-wrap items-end gap-3 p-4 no-print" onsubmit="return confirm('Bayarkan gaji? Jurnal akan dibuat dan draft dikunci.')">@csrf
            <x-field name="tanggal_bayar" label="Tanggal bayar" type="date" :value="today()->format('Y-m-d')" required />
            <x-field name="akun" label="Dari" type="select" :options="['bank' => 'Bank', 'kas' => 'Kas']" />
            <button class="btn btn-primary"><x-icon name="check" class="size-4" /> Bayarkan {{ rp($g->total_netto) }}</button>
        </form>
    @endif
    <p class="mt-4 text-xs text-slate-500">PPh 21 di sini adalah estimasi tarif efektif bulanan; sesuaikan dengan tabel TER PMK 168/2023 dan status PTKP masing-masing pegawai.</p>
</x-layouts.app>
