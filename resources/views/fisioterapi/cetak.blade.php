@php $pasien = $p->pasien; @endphp
<x-layouts.print :title="'Program fisioterapi '.$pasien->nama">
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <x-logo-outlet class="size-12" />
                <div>
                    <div class="text-lg font-extrabold">{{ $klinik['nama'] }}</div>
                    <div class="text-xs text-slate-600">{{ $klinik['alamat'] }} @if($klinik['telepon'])· Telp. {{ $klinik['telepon'] }}@endif</div>
                </div>
            </div>
            <div class="text-right text-xs">{{ \App\Models\FisioProgram::STATUS[$p->status][0] }}</div>
        </div>

        <h1 class="mt-5 text-center text-base font-extrabold uppercase tracking-wider">Lembar Program Fisioterapi</h1>

        <div class="mt-4 grid grid-cols-2 gap-x-8 gap-y-1 text-xs">
            <div class="flex"><span class="w-32 text-slate-500">Nama</span><b>{{ $pasien->nama }}</b></div>
            <div class="flex"><span class="w-32 text-slate-500">No. RM</span>{{ $pasien->no_rm }}</div>
            <div class="flex"><span class="w-32 text-slate-500">JK / Umur</span>{{ $pasien->jenis_kelamin }} / {{ $pasien->umur }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Dokter perujuk</span>{{ $p->dokter->nama }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Mulai</span>{{ $p->mulai->format('d/m/Y') }}</div>
            <div class="flex"><span class="w-32 text-slate-500">Rencana</span>{{ $p->rencana_sesi }} sesi @if($p->frekuensi)· {{ $p->frekuensi }}@endif</div>
        </div>

        <table class="mt-5 w-full text-xs">
            <tbody class="divide-y divide-slate-100 align-top">
                <tr><td class="w-44 py-1 text-slate-500">Diagnosa medis</td><td>{{ $p->diagnosa_medis }} @if($p->icd10)({{ $p->icd10->kode }})@endif</td></tr>
                <tr><td class="py-1 text-slate-500">Keluhan</td><td class="whitespace-pre-line">{{ $p->keluhan }}</td></tr>
                <tr><td class="py-1 text-slate-500">Nyeri awal (VAS)</td><td>{{ $p->vas_awal ?? '—' }}</td></tr>
                @if($p->rom)<tr><td class="py-1 text-slate-500">ROM</td><td class="whitespace-pre-line">{{ $p->rom }}</td></tr>@endif
                @if($p->kekuatan_otot)<tr><td class="py-1 text-slate-500">Kekuatan otot</td><td class="whitespace-pre-line">{{ $p->kekuatan_otot }}</td></tr>@endif
                @if($p->pemeriksaan_khusus)<tr><td class="py-1 text-slate-500">Pemeriksaan khusus</td><td class="whitespace-pre-line">{{ $p->pemeriksaan_khusus }}</td></tr>@endif
                <tr><td class="py-1 text-slate-500">Diagnosa fisioterapi</td><td class="whitespace-pre-line">{{ $p->diagnosa_fisio }}</td></tr>
                @if($p->tujuan)<tr><td class="py-1 text-slate-500">Tujuan</td><td class="whitespace-pre-line">{{ $p->tujuan }}</td></tr>@endif
            </tbody>
        </table>

        <table class="mt-5 w-full text-xs">
            <thead><tr class="border-b-2 border-slate-800 text-left"><th class="py-1.5">Sesi</th><th>Tanggal</th><th>Tindakan</th><th>VAS</th><th>Catatan</th><th>Fisioterapis</th></tr></thead>
            <tbody class="divide-y divide-slate-100 align-top">
            @forelse($p->sesis as $s)
                <tr><td class="py-1">{{ $s->sesi_ke }}</td><td>{{ $s->waktu->format('d/m/Y') }}</td><td>{{ $s->kunjungan->tindakans->map(fn ($t) => $t->tindakan->nama)->join(', ') }}</td>
                    <td>{{ $s->vas_sebelum ?? '—' }}→{{ $s->vas_sesudah ?? '—' }}</td><td class="whitespace-pre-line">{{ $s->catatan }}</td><td>{{ $s->fisioterapis?->name }}</td></tr>
            @empty
                <tr><td colspan="6" class="py-2 text-slate-400">Belum ada sesi.</td></tr>
            @endforelse
            </tbody>
        </table>

        @if($p->evaluasi)<div class="mt-5 text-xs"><b>Evaluasi ({{ $p->selesai_at?->format('d/m/Y') }}):</b> VAS akhir {{ $p->vas_akhir ?? '—' }}. <span class="whitespace-pre-line">{{ $p->evaluasi }}</span></div>@endif

        <div class="mt-10 flex justify-end text-center text-xs">
            <div>
                <div>{{ now()->translatedFormat('d F Y') }}</div>
                <div>Fisioterapis</div>
                <div class="mt-14 font-bold underline">{{ $p->fisioterapis?->name }}</div>
            </div>
        </div>
    </div>
</x-layouts.print>
