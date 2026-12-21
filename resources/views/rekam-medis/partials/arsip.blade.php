<div class="card">
    <div class="card-head"><div class="card-title">Riwayat sebelum 2021</div><span class="text-xs text-slate-400">No. RM lama {{ $pasien->no_rm_lama }}</span></div>
    <div class="space-y-2 border-b border-slate-100 px-5 py-3 text-sm">
        <p class="text-slate-500">Data aplikasi lama. Tidak ada tanda vital, SOAP, hasil lab, atau aturan pakai obat.</p>
        @if($nomorGanda)
            <p class="rounded-lg bg-rose-50 px-3 py-2 font-semibold text-rose-700 ring-1 ring-rose-200">Nomor RM lama ini dipakai lebih dari satu pasien. Riwayat di bawah bisa tercampur; pastikan sebelum dipakai.</p>
        @endif
    </div>
    @if($arsip === null)
        <p class="px-5 py-4 text-sm text-slate-400">Arsip tidak tersedia di server ini.</p>
    @else
        <div class="divide-y divide-slate-100">
            @forelse($arsip as $a)
                <div class="px-5 py-4 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <b class="text-slate-800">{{ str_starts_with($a['tanggal'], '0000') ? 'Tanggal kosong' : \Illuminate\Support\Carbon::parse($a['tanggal'])->translatedFormat('d F Y') }}</b>
                        <x-badge color="slate">{{ $a['jenis'] }}</x-badge>
                        <span class="text-xs text-slate-500">{{ $a['dokter'] }}</span>
                    </div>
                    @foreach(['diagnosa' => 'Diagnosa', 'obat' => 'Obat', 'tindakan' => 'Tindakan', 'lab' => 'Lab', 'elektro' => 'Elektro'] as $kunci => $label)
                        @if($a['rincian'][$kunci])
                            <div class="mt-1"><span class="text-slate-500">{{ $label }}:</span>
                                {{ collect($a['rincian'][$kunci])->map(fn ($r) => ($kunci === 'diagnosa' ? $r['kode'].' ' : '').($r['nama'] ?? $r['kode']).($r['jumlah'] ? ' ×'.$r['jumlah'] : ''))->implode('; ') }}</div>
                        @endif
                    @endforeach
                </div>
            @empty
                <p class="px-5 py-4 text-sm text-slate-400">Tidak ada riwayat di aplikasi lama.</p>
            @endforelse
        </div>
    @endif
</div>
