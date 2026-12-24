<x-layouts.print title="Resume Medis {{ $kunjungan->pasien->no_rm }}">
    @php $p = $kunjungan->pasien; $pm = $kunjungan->pemeriksaan; @endphp
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-brand-600 pb-4">
            <div class="flex items-center gap-3"><x-logo-outlet class="size-12" /><div><div class="text-lg font-extrabold text-brand-700">{{ $klinik['nama'] }}</div><div class="text-xs text-slate-500">{{ $klinik['alamat'] }}</div></div></div>
            <div class="text-right"><div class="text-sm font-bold uppercase tracking-wider">Resume Medis Rawat Jalan</div><div class="text-xs text-slate-500">{{ $kunjungan->no_registrasi }}</div></div>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-x-8 gap-y-1 text-sm">
            <div><span class="inline-block w-28 text-slate-500">No. RM</span>: <b class="font-mono">{{ $p->no_rm }}</b></div>
            <div><span class="inline-block w-28 text-slate-500">Tanggal</span>: {{ $kunjungan->tanggal->translatedFormat('d F Y') }}</div>
            <div><span class="inline-block w-28 text-slate-500">Nama</span>: <b>{{ $p->nama }}</b></div>
            <div><span class="inline-block w-28 text-slate-500">Poli</span>: {{ $kunjungan->poli->nama }}</div>
            <div><span class="inline-block w-28 text-slate-500">JK / Umur</span>: {{ $p->jenis_kelamin }} / {{ $p->umur }}</div>
            <div><span class="inline-block w-28 text-slate-500">Dokter</span>: {{ $kunjungan->dokter->nama }}</div>
            <div><span class="inline-block w-28 text-slate-500">Alergi</span>: {{ $p->alergi_lengkap ?: '-' }}</div>
            <div><span class="inline-block w-28 text-slate-500">Penjamin</span>: {{ $kunjungan->penjamin->nama }}</div>
        </div>
        @if($pm)
            <div class="mt-5 grid grid-cols-4 gap-2 rounded-xl bg-slate-50 p-3 text-center text-sm print:ring-1 print:ring-slate-300">
                @foreach(['TD' => [$pm->tekanan_darah, 'mmHg'], 'Nadi' => [$pm->nadi, 'x/m'], 'Suhu' => [$pm->suhu, '°C'], 'RR' => [$pm->respirasi, 'x/m'], 'SpO₂' => [$pm->spo2, '%'], 'BB' => [$pm->berat_badan, 'kg'], 'TB' => [$pm->tinggi_badan, 'cm'], 'IMT' => [$pm->imt, '']] as $k => [$v, $s])
                    <div><div class="text-[11px] text-slate-500">{{ $k }}</div><div class="font-semibold">{{ $v !== null && $v !== '' ? "$v $s" : '-' }}</div></div>
                @endforeach
            </div>
            <div class="mt-5 space-y-3 text-sm">
                @foreach(['S — Subjektif' => $pm->subjektif, 'O — Objektif' => $pm->objektif, 'A — Asesmen' => $pm->asesmen, 'P — Plan' => $pm->plan] as $k => $v)
                    <div><div class="font-bold text-slate-800">{{ $k }}</div><div class="whitespace-pre-line text-slate-700">{{ $v ?: '-' }}</div></div>
                @endforeach
            </div>
        @endif
        @if($as = $kunjungan->asesmenAwal)
            <div class="mt-5 text-sm">
                <div class="mb-1 flex items-baseline justify-between"><span class="font-bold text-slate-800">Asesmen awal rawat jalan</span><span class="text-xs text-slate-500">Kelengkapan {{ $as->kelengkapan }}% · {{ $as->petugas?->name }}</span></div>
                @if($temuan = $as->temuan())<div class="mb-2 rounded-lg bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 print:ring-1 print:ring-amber-300">Perhatian: {{ implode(' · ', $temuan) }}</div>@endif
                <table class="w-full text-xs">
                    @foreach(\App\Models\Asesmen::katalog() as $b => $bagian)
                        @php $baris = collect($bagian['item'])->filter(fn ($i, $k) => isset($as->data[$b][$k]) || isset($as->data[$b][$k.'_ket'])); @endphp
                        @continue($baris->isEmpty())
                        <tr><td colspan="2" class="pt-2 font-semibold text-slate-700">{{ $bagian['judul'] }}@if($b === 'gizi' && $as->skor_gizi !== null) — skor MST {{ $as->skor_gizi }}{{ $as->risikoGizi() ? ' (berisiko)' : '' }}@endif</td></tr>
                        @foreach($baris as $k => $item)
                            <tr class="align-top"><td class="w-64 py-0.5 pl-3 text-slate-500">{{ $item['label'] }}</td><td class="py-0.5">{{ \App\Models\Asesmen::teksJawaban($item, $as->data[$b][$k] ?? null, $as->data[$b][$k.'_ket'] ?? null) }}</td></tr>
                        @endforeach
                    @endforeach
                </table>
            </div>
        @endif
        @if($kunjungan->odontogram)
            <div class="mt-5 break-inside-avoid text-sm">
                <div class="mb-2 font-bold text-slate-800">Odontogram</div>
                <x-odontogram :data="$kunjungan->odontogram->data" />
                @if($kunjungan->odontogram->catatan)<div class="mt-2"><span class="text-slate-500">Catatan:</span> {{ $kunjungan->odontogram->catatan }}</div>@endif
                @foreach($kunjungan->odontogram->ringkasMulut() + $kunjungan->odontogram->ringkasKlinis() as $labelMulut => $teksMulut)<div class="mt-1"><span class="text-slate-500">{{ $labelMulut }}:</span> {{ $teksMulut }}</div>@endforeach
            </div>
        @endif
        @if($kunjungan->keluhan)
            <div class="mt-5 text-sm"><div class="font-bold text-slate-800">Keluhan</div><p>{{ $kunjungan->keluhan }}</p></div>
        @endif
        <div class="mt-5 text-sm"><div class="font-bold text-slate-800">Diagnosa</div>
            <ul class="list-disc pl-5">@forelse($kunjungan->diagnosas as $d)<li><b class="font-mono">{{ $d->icd10->kode }}</b> {{ $d->icd10->nama }} <span class="text-slate-400">({{ $d->jenis }})</span></li>@empty<li>-</li>@endforelse</ul>
        </div>
        @if($kunjungan->imunisasis->isNotEmpty())
            <div class="mt-3 text-sm"><div class="font-bold text-slate-800">Imunisasi</div><ul class="list-disc pl-5">@foreach($kunjungan->imunisasis as $im)<li>{{ $im->vaksin->nama }} — dosis ke-{{ $im->dosis_ke }}, batch {{ $im->no_batch }}, {{ \App\Models\Imunisasi::RUTE[$im->rute] ?? $im->rute }}@if($im->lokasi) ({{ \App\Models\Imunisasi::LOKASI[$im->lokasi] }})@endif @if($im->catatan)— {{ $im->catatan }}@endif</li>@endforeach</ul></div>
        @endif
        @if($kunjungan->tindakans->isNotEmpty())
            <div class="mt-3 text-sm"><div class="font-bold text-slate-800">Tindakan</div><ul class="list-disc pl-5">@foreach($kunjungan->tindakans as $t)<li>{{ $t->tindakan->nama }} × {{ $t->qty }}</li>@endforeach</ul></div>
        @endif
        @foreach($kunjungan->orderPenunjangs ?? [] as $o)
            <div class="mt-3 text-sm"><div class="font-bold text-slate-800">{{ $o->jenisLabel() }} <span class="font-mono text-xs font-normal text-slate-500">{{ $o->no_order }}</span>
                @if($o->status !== 'selesai')<span class="text-xs font-normal text-amber-700">— hasil belum divalidasi</span>@endif</div>
                @if($o->status === 'selesai')
                    <ul class="list-disc pl-5">
                    @foreach($o->items as $i)
                        <li>{{ $i->tindakan->nama }}:
                            @foreach($i->hasil['parameter'] ?? [] as $par){{ $par['nama'] }} {{ $par['nilai'] }} {{ $par['satuan'] }}@if($par['flag']) <b>({{ $par['flag'] }})</b>@endif{{ $loop->last ? '' : '; ' }}@endforeach
                            {{ $i->hasil['nilai'] ?? '' }}@if(filled($i->hasil['kesan'] ?? null)) Kesan: {{ $i->hasil['kesan'] }}@endif
                        </li>
                    @endforeach
                    </ul>
                    <div class="text-xs text-slate-500">Divalidasi {{ $o->validator?->name }}, {{ $o->selesai_at?->format('d/m/Y H:i') }}</div>
                @else
                    <div>{{ $o->items->map(fn ($i) => $i->tindakan->nama)->implode(', ') }}</div>
                @endif
            </div>
        @endforeach
        @if($kunjungan->resep)
            <div class="mt-3 text-sm"><div class="font-bold text-slate-800">Resep</div><ul class="list-disc pl-5">@foreach($kunjungan->resep->items as $r)<li>{{ $r->obat->nama }} — {{ $r->qty }} {{ $r->obat->satuan }} — <i>{{ $r->aturan_pakai }}</i></li>@endforeach</ul></div>
        @endif
        @if($pm)
            @if($pm->kondisi_pulang)<div class="mt-3 text-sm"><b>Kondisi saat pulang:</b> {{ config('satusehat_kondisi_pulang.'.$pm->kondisi_pulang.'.0') }}</div>@endif
            <div class="mt-3 text-sm"><b>Tindak lanjut:</b> {{ ucfirst($pm->tindak_lanjut) }} @if($pm->tanggal_kontrol) — kontrol {{ $pm->tanggal_kontrol->translatedFormat('d F Y') }} @endif
                @if($kunjungan->rujukan) — dirujuk ke <b>{{ $kunjungan->rujukan->tujuanLabel() }}</b>, {{ $kunjungan->rujukan->nm_ppk }} @if($kunjungan->rujukan->no_rujukan)(No. {{ $kunjungan->rujukan->no_rujukan }})@endif
                    <a href="{{ route('rujukan.cetak', $kunjungan->rujukan) }}" class="no-print text-brand-700 underline">cetak surat</a>@endif
            </div>
        @endif
        @if($pm && $pm->addendums->isNotEmpty())
            <div class="mt-4 text-sm"><div class="font-bold text-slate-800">Addendum</div>
                @foreach($pm->addendums as $ad)
                    <div class="mt-1 break-inside-avoid border-l-2 border-violet-400 pl-3"><div class="text-xs text-slate-500">{{ $ad->created_at->format('d/m/Y H:i') }} · {{ $ad->user->name }} · alasan: {{ $ad->alasan }}</div><div class="whitespace-pre-line">{{ $ad->isi }}</div></div>
                @endforeach
            </div>
        @endif
        @if($pm?->isFinal() && auth()->user()->hasRole('dokter'))
            <form method="POST" action="{{ route('rekam-medis.addendum', $kunjungan) }}" class="no-print mt-4 space-y-2 rounded-xl bg-violet-50 p-4 ring-1 ring-violet-100">
                @csrf
                <div class="text-sm font-bold text-violet-800">Tambah addendum</div>
                <textarea name="isi" rows="3" class="input" placeholder="Koreksi / tambahan catatan klinis" required>{{ old('isi') }}</textarea>
                <input name="alasan" class="input" placeholder="Alasan koreksi (mis. hasil lab menyusul)" value="{{ old('alasan') }}" required>
                @if($errors->any())<p class="text-xs text-rose-600">{{ $errors->first() }}</p>@endif
                @if(session('success'))<p class="text-xs text-emerald-700">{{ session('success') }}</p>@endif
                <button class="btn btn-primary btn-sm">Simpan addendum</button>
            </form>
        @endif
        <div class="mt-12 flex items-end justify-between gap-6 text-sm">
            <div class="text-[11px] text-slate-500">
                @if($pm?->isFinal())
                    Ditandatangani secara elektronik oleh <b>{{ $pm->finalOleh?->name }}</b><br>{{ $pm->final_at->translatedFormat('d F Y H:i') }}<br>
                    <span class="font-mono">{{ substr($pm->hash, 0, 16) }}</span>
                    @unless($pm->utuh())<div class="font-bold text-rose-600">PERINGATAN: isi berubah setelah finalisasi.</div>@endunless
                @elseif($pm)
                    <span class="font-semibold text-amber-700">DRAF — belum difinalisasi</span>
                @endif
            </div>
            <div class="text-center"><div>Dokter pemeriksa,</div><div class="mt-16 font-bold underline">{{ $kunjungan->dokter->nama }}</div><div class="text-xs text-slate-500">{{ $kunjungan->dokter->sip }}</div></div>
        </div>
    </div>
</x-layouts.print>
