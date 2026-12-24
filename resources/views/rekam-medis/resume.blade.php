<x-layouts.print title="Resume Medis {{ $pasien->no_rm }}">
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <x-logo-outlet class="size-12" />
                <div>
                <div class="text-lg font-extrabold">{{ $klinik['nama'] }}</div>
                <div class="text-xs text-slate-600">{{ $klinik['alamat'] }} @if($klinik['telepon'])· Telp. {{ $klinik['telepon'] }}@endif</div>
                </div>
            </div>
            <div class="text-right"><div class="font-bold uppercase tracking-wider">Resume Medis</div><div class="text-xs text-slate-500">Dicetak {{ now()->translatedFormat('d F Y H:i') }}</div></div>
        </div>

        <div class="overflow-x-auto"><table class="mt-4 w-full">
            <tbody>
            @foreach([
                ['No. RM', $pasien->no_rm, 'Jenis kelamin', $pasien->jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan'],
                ['Nama', $pasien->nama, 'Tgl lahir / umur', ($pasien->tanggal_lahir?->translatedFormat('d F Y') ?? 'Belum diisi').' / '.$pasien->umur],
                ['NIK', $pasien->nik ?: '-', 'Gol. darah', $pasien->golongan_darah ?: '-'],
                ['Penjamin', ($pasien->penjamin?->nama ?? '-').($pasien->no_kartu ? ' · '.$pasien->no_kartu : ''), 'Telepon', $pasien->telepon ?: '-'],
            ] as [$a, $b, $c, $d])
                <tr><td class="w-28 py-0.5 text-slate-600">{{ $a }}</td><td class="py-0.5">: <b>{{ $b }}</b></td><td class="w-32 py-0.5 text-slate-600">{{ $c }}</td><td class="py-0.5">: {{ $d }}</td></tr>
            @endforeach
            </tbody>
        </table></div>

        <div class="mt-4 grid grid-cols-3 gap-3 rounded-lg bg-slate-50 p-3 print:ring-1 print:ring-slate-300">
            <div><div class="text-xs font-bold text-rose-700">Alergi</div>{{ $pasien->alergi_lengkap ?: 'Tidak ada' }}</div>
            <div><div class="text-xs font-bold text-slate-600">Riwayat penyakit dahulu</div>{{ $pasien->riwayat_penyakit ?: '-' }}</div>
            <div><div class="text-xs font-bold text-slate-600">Riwayat keluarga</div>{{ $pasien->riwayat_keluarga ?: '-' }}</div>
        </div>

        <h2 class="mt-5 border-b border-slate-300 pb-1 font-bold uppercase tracking-wide">Daftar masalah</h2>
        <div class="overflow-x-auto"><table class="mt-1 w-full">
            <thead><tr class="text-left text-xs text-slate-500"><th class="py-1">ICD-10</th><th>Diagnosa</th><th>Pertama</th><th>Terakhir</th><th class="text-right">Frek.</th></tr></thead>
            <tbody>
            @forelse($masalah as $m)
                <tr class="border-t border-slate-100"><td class="py-1 font-mono font-semibold">{{ $m['icd']->kode }}</td><td>{{ $m['icd']->nama }}</td><td>{{ $m['pertama']->format('d/m/Y') }}</td><td>{{ $m['terakhir']->format('d/m/Y') }}</td><td class="text-right">{{ $m['kali'] }}×</td></tr>
            @empty
                <tr><td colspan="5" class="py-1 text-slate-500">-</td></tr>
            @endforelse
            </tbody>
        </table></div>

        @if($obat->isNotEmpty())
        <h2 class="mt-5 border-b border-slate-300 pb-1 font-bold uppercase tracking-wide">Riwayat pengobatan</h2>
        <ul class="mt-1 list-disc pl-5">
            @foreach($obat as $o)<li>{{ $o['obat']->nama }} — {{ $o['aturan'] }} <span class="text-slate-500">(terakhir {{ $o['terakhir']->format('d/m/Y') }}, {{ $o['kali'] }}×)</span></li>@endforeach
        </ul>
        @endif

        <h2 class="mt-5 border-b border-slate-300 pb-1 font-bold uppercase tracking-wide">Ringkasan kunjungan</h2>
        <div class="overflow-x-auto"><table class="mt-1 w-full">
            <thead><tr class="text-left text-xs text-slate-500"><th class="py-1">Tanggal</th><th>Poli / dokter</th><th>TD</th><th>Diagnosa</th><th>Terapi / tindak lanjut</th></tr></thead>
            <tbody>
            @forelse($kunjungans->take(20) as $k)
                @php $pm = $k->pemeriksaan; @endphp
                <tr class="break-inside-avoid border-t border-slate-100 align-top">
                    <td class="whitespace-nowrap py-1">{{ $k->tanggal->format('d/m/Y') }}</td>
                    <td class="py-1">{{ $k->poli->nama }}<div class="text-xs text-slate-500">{{ $k->dokter->nama }}</div></td>
                    <td class="py-1 whitespace-nowrap">{{ $pm?->tekanan_darah ?: '-' }}</td>
                    <td class="py-1">@foreach($k->diagnosas as $d)<div><span class="font-mono">{{ $d->icd10->kode }}</span> {{ $d->icd10->nama }}</div>@endforeach
                        @if($k->keluhan)<div class="text-xs text-slate-600">Keluhan: {{ $k->keluhan }}</div>@endif</td>
                    <td class="py-1 text-xs">
                        {{ $k->resep?->items->map(fn ($i) => $i->obat->nama)->join(', ') }}
                        @if($pm)<div class="text-slate-600">{{ ucfirst($pm->tindak_lanjut) }}@if($k->rujukan) → {{ $k->rujukan->nm_ppk }}@endif</div>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-1 text-slate-500">Belum ada kunjungan.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($kunjungans->count() > 20)<p class="mt-1 text-xs text-slate-500">Menampilkan 20 dari {{ $kunjungans->count() }} kunjungan.</p>@endif

        <div class="mt-10 flex justify-end text-center">
            <div><div>{{ now()->translatedFormat('d F Y') }}</div><div>Yang membuat resume,</div><div class="mt-16 font-bold underline">{{ auth()->user()->name }}</div></div>
        </div>
        <p class="mt-6 text-[10px] text-slate-400">Dokumen ini berisi data rahasia medis pasien. Dilarang memperbanyak tanpa izin.</p>
    </div>
</x-layouts.print>
