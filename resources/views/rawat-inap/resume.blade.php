<x-layouts.print :title="'Resume Pulang '.$ri->pasien->nama">
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3"><x-logo-outlet class="size-12" /><div><div class="text-lg font-extrabold text-brand-700">{{ $klinik['nama'] }}</div><div class="text-xs text-slate-500">{{ $klinik['alamat'] }} · {{ $klinik['telepon'] }}</div></div></div>
            <div class="text-right"><div class="text-xl font-black">RESUME MEDIS PULANG</div><div class="font-mono text-xs">{{ $ri->no_ranap }}</div></div>
        </div>
        <table class="mt-4 w-full">
            <tr><td class="w-40 py-0.5 text-slate-500">Nama pasien</td><td class="font-semibold">{{ $ri->pasien->nama }} ({{ $ri->pasien->jenis_kelamin }}, {{ $ri->pasien->umur }})</td></tr>
            <tr><td class="py-0.5 text-slate-500">No. RM</td><td>{{ $ri->pasien->no_rm }}</td></tr>
            <tr><td class="py-0.5 text-slate-500">Tanggal masuk</td><td>{{ $ri->masuk_at->translatedFormat('d F Y H:i') }} ({{ \App\Models\RawatInap::ASAL[$ri->asal] }})</td></tr>
            <tr><td class="py-0.5 text-slate-500">Tanggal keluar</td><td>{{ $ri->keluar_at->translatedFormat('d F Y H:i') }} — {{ $ri->lamaRawat() }} hari</td></tr>
            <tr><td class="py-0.5 text-slate-500">Ruang</td><td>{{ $ri->kamars->map(fn ($k) => $k->bed->label())->join(' → ') }}</td></tr>
            <tr><td class="py-0.5 text-slate-500">DPJP</td><td>{{ $ri->dokter->nama }}</td></tr>
            <tr><td class="py-0.5 text-slate-500">Penjamin</td><td>{{ $ri->penjamin->nama }}</td></tr>
        </table>
        @foreach([['Diagnosa masuk', $ri->diagnosa_masuk], ['Diagnosa utama', $ri->diagnosaAkhir ? $ri->diagnosaAkhir->kode.' — '.$ri->diagnosaAkhir->nama : null],
                  ['Ringkasan perawatan', $ri->resume], ['Obat pulang', $ri->obat_pulang], ['Instruksi / edukasi', $ri->instruksi_pulang],
                  ['Keadaan pulang', \App\Models\RawatInap::CARA_PULANG[$ri->cara_pulang] ?? null],
                  ['Kontrol', $ri->tanggal_kontrol?->translatedFormat('l, d F Y')]] as [$l, $v])
            @if($v)<div class="mt-4"><div class="font-bold uppercase tracking-wide text-slate-500">{{ $l }}</div><div class="whitespace-pre-line">{{ $v }}</div></div>@endif
        @endforeach
        <div class="mt-16 flex justify-end text-center"><div>{{ $ri->keluar_at->translatedFormat('d F Y') }}<br>Dokter Penanggung Jawab,<div class="mt-16 font-semibold">{{ $ri->dokter->nama }}</div><div class="text-xs">{{ $ri->dokter->sip }}</div></div></div>
    </div>
</x-layouts.print>
