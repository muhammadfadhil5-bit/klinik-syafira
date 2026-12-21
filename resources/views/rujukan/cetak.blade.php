<x-layouts.print title="Surat Rujukan {{ $r->no_rujukan ?? $r->id }}">
    @php $k = $r->kunjungan; $p = $k->pasien; $pm = $k->pemeriksaan; @endphp
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <x-logo-outlet class="size-12" />
                <div>
                <div class="text-lg font-extrabold">{{ $klinik['nama'] }}</div>
                <div class="text-xs text-slate-600">{{ $klinik['alamat'] }} @if($klinik['telepon'])· Telp. {{ $klinik['telepon'] }}@endif</div>
                </div>
            </div>
            @if($r->isBpjs())
                <div class="rounded-lg border-2 border-emerald-700 px-3 py-1 text-center text-xs font-bold text-emerald-800">BPJS KESEHATAN<br><span class="font-normal">Rujukan FKTP</span></div>
            @endif
        </div>

        <h1 class="mt-5 text-center text-base font-extrabold uppercase tracking-wider underline">Surat Rujukan</h1>
        <div class="text-center text-xs text-slate-600">No. {{ $r->no_rujukan ?: '—' }}</div>

        <div class="mt-5 space-y-1">
            <div>Kepada Yth. <b>TS Dokter {{ $r->tujuanLabel() }}</b></div>
            <div>di <b>{{ $r->nm_ppk }}</b>@if($r->kd_ppk) <span class="text-slate-500">({{ $r->kd_ppk }})</span>@endif</div>
            @if($r->alamat_ppk)<div class="text-slate-600">{{ $r->alamat_ppk }}</div>@endif
        </div>

        <p class="mt-4">Mohon pemeriksaan dan penanganan lebih lanjut terhadap pasien:</p>
        <table class="mt-2 w-full">
            <tbody>
            @foreach([
                'Nama' => $p->nama.' ('.($p->jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan').')',
                'Tanggal lahir / umur' => ($p->tanggal_lahir?->translatedFormat('d F Y') ?? 'Belum diisi').' / '.$p->umur,
                'No. RM' => $p->no_rm,
                'No. kartu BPJS' => $r->isBpjs() ? $p->no_kartu : null,
                'Alamat' => $p->alamat,
            ] as $l => $val)
                @if($val !== null)<tr><td class="w-44 py-0.5 align-top text-slate-600">{{ $l }}</td><td class="py-0.5">: {{ $val }}</td></tr>@endif
            @endforeach
            </tbody>
        </table>

        <div class="mt-4 space-y-2">
            <div><b>Anamnesa:</b> {{ $pm?->subjektif ?: $k->keluhan ?: '-' }}</div>
            @if($pm)
                <div><b>Pemeriksaan fisik:</b> TD {{ $pm->tekanan_darah ?: '-' }} mmHg, Nadi {{ $pm->nadi ?: '-' }} x/m, Suhu {{ $pm->suhu ?: '-' }} °C, RR {{ $pm->respirasi ?: '-' }} x/m, SpO₂ {{ $pm->spo2 ?: '-' }}%. {{ $pm->objektif }}</div>
            @endif
            <div><b>Diagnosa:</b>
                @foreach($k->diagnosas as $d){{ $d->icd10->nama }} ({{ $d->icd10->kode }})@if(!$loop->last), @endif @endforeach
            </div>
            @if($r->kd_tacc > 0)<div><b>Kriteria TACC:</b> {{ \App\Models\Rujukan::TACC[$r->kd_tacc] ?? $r->kd_tacc }} — {{ $r->alasan_tacc }}</div>@endif
            <div><b>Terapi yang telah diberikan:</b>
                {{ collect([$k->tindakans->map(fn ($t) => $t->tindakan->nama)->join(', '), $k->resep?->items->map(fn ($i) => $i->obat->nama.' '.$i->qty.' '.$i->obat->satuan)->join(', ')])->filter()->join('; ') ?: '-' }}
            </div>
            @if($r->catatan)<div><b>Catatan:</b> {{ $r->catatan }}</div>@endif
        </div>

        <div class="mt-4 rounded-lg bg-slate-50 px-3 py-2 text-xs print:ring-1 print:ring-slate-300">
            Rencana berkunjung: <b>{{ $r->tgl_est_rujuk?->translatedFormat('d F Y') ?? '-' }}</b>
            @if($r->tgl_akhir_rujuk) · Berlaku s.d. <b>{{ $r->tgl_akhir_rujuk->translatedFormat('d F Y') }}</b>@endif
            @if($r->nm_sarana) · Sarana: {{ $r->nm_sarana }}@endif
        </div>

        <p class="mt-4">Atas bantuan dan kerja samanya kami ucapkan terima kasih.</p>
        <div class="mt-8 flex justify-end text-center">
            <div>
                <div>{{ $k->tanggal->translatedFormat('d F Y') }}</div>
                <div>Dokter pemeriksa,</div>
                <div class="mt-16 font-bold underline">{{ $k->dokter->nama }}</div>
                <div class="text-xs text-slate-500">{{ $k->dokter->sip }}</div>
            </div>
        </div>
    </div>
</x-layouts.print>
