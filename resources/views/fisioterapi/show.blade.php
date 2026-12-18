@php
    $pasien = $p->pasien;
    $aktif = $p->status === 'aktif';
    $bawaan = collect($p->modalitas ?? [])->map(fn ($v) => (int) $v)->all();
    $dipilih = collect(old('modalitas', $bawaan))->map(fn ($v) => (int) $v)->all();
    $vas = $p->sesis->map(fn ($s) => ['ke' => $s->sesi_ke, 'a' => $s->vas_sebelum, 'b' => $s->vas_sesudah])->values();
    $sesiHariIni = $p->sesis->first(fn ($s) => $s->waktu->isToday());
@endphp
<x-layouts.app :title="'Fisioterapi — '.$pasien->nama">
    <a href="{{ route('fisioterapi.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Fisioterapi</a>

    <div class="card mb-6 flex flex-wrap items-center gap-4 p-5">
        <div class="min-w-48 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-extrabold text-slate-800">{{ $pasien->nama }}</h1>
                <x-badge :color="$p->statusWarna()">{{ $p->statusLabel() }}</x-badge>
                @if($p->perluEvaluasi())<x-badge color="amber">Perlu evaluasi</x-badge>@endif
            </div>
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                <span>RM <b class="font-mono text-slate-700">{{ $pasien->no_rm }}</b></span><span>{{ $pasien->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ $pasien->umur }}</span>
                <span>Mulai {{ $p->mulai->translatedFormat('d M Y') }}</span><span>Perujuk {{ $p->dokter->nama }}</span>
                @if($p->fisioterapis)<span>Fisioterapis {{ $p->fisioterapis->name }}</span>@endif
            </div>
            <div class="mt-1 text-sm"><b>Diagnosa:</b> {{ $p->diagnosa_medis }}@if($p->icd10) <span class="font-mono text-xs text-brand-700">({{ $p->icd10->kode }})</span>@endif</div>
            @if($pasien->alergi_lengkap)<div class="mt-1 text-xs font-semibold text-rose-700">⚠ Alergi: {{ $pasien->alergi_lengkap }}</div>@endif
        </div>
        <div class="flex flex-wrap gap-2">
            @if($aktif)<a href="{{ route('fisioterapi.edit', $p) }}" class="btn btn-secondary"><x-icon name="edit" class="size-4" /> Ubah program</a>@endif
            <a href="{{ route('fisioterapi.cetak', $p) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</a>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Asesmen & rencana</div><span class="text-sm font-semibold text-slate-600">{{ $p->sesis->count() }} / {{ $p->rencana_sesi }} sesi @if($p->frekuensi)· {{ $p->frekuensi }}@endif</span></div>
                <div class="card-body grid gap-4 text-sm md:grid-cols-2">
                    <div><div class="text-xs font-semibold text-slate-500">Keluhan</div><div class="whitespace-pre-line">{{ $p->keluhan }}</div></div>
                    <div><div class="text-xs font-semibold text-slate-500">Nyeri awal (VAS)</div><div class="text-lg font-bold">{{ $p->vas_awal ?? '—' }}</div></div>
                    @if($p->rom)<div><div class="text-xs font-semibold text-slate-500">ROM</div><div class="whitespace-pre-line">{{ $p->rom }}</div></div>@endif
                    @if($p->kekuatan_otot)<div><div class="text-xs font-semibold text-slate-500">Kekuatan otot (MMT)</div><div class="whitespace-pre-line">{{ $p->kekuatan_otot }}</div></div>@endif
                    @if($p->pemeriksaan_khusus)<div class="md:col-span-2"><div class="text-xs font-semibold text-slate-500">Pemeriksaan khusus</div><div class="whitespace-pre-line">{{ $p->pemeriksaan_khusus }}</div></div>@endif
                    <div class="md:col-span-2"><div class="text-xs font-semibold text-slate-500">Diagnosa fisioterapi</div><div class="whitespace-pre-line">{{ $p->diagnosa_fisio }}</div></div>
                    @if($p->tujuan)<div class="md:col-span-2"><div class="text-xs font-semibold text-slate-500">Tujuan</div><div class="whitespace-pre-line">{{ $p->tujuan }}</div></div>@endif
                </div>
            </div>

            @if($vas->filter(fn ($v) => $v['a'] !== null || $v['b'] !== null)->isNotEmpty())
                @php
                    $W = 600; $H = 140; $kiri = 26; $n = max(2, $vas->count());
                    $x = fn ($i) => $kiri + $i / ($n - 1) * ($W - $kiri - 12);
                    $y = fn ($v) => 10 + (10 - $v) / 10 * ($H - 30);
                    $garis = fn ($k) => $vas->map(fn ($v, $i) => $v[$k] === null ? null : round($x($i), 1).','.round($y($v[$k]), 1))->filter()->join(' ');
                @endphp
                <div class="card">
                    <div class="card-head"><div class="card-title">Perkembangan nyeri (VAS)</div>
                        <div class="flex gap-3 text-xs text-slate-500"><span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-4 bg-rose-400"></span> sebelum</span><span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-4 bg-emerald-500"></span> sesudah</span></div></div>
                    <div class="card-body overflow-x-auto">
                        <svg viewBox="0 0 {{ $W }} {{ $H }}" class="w-full min-w-[420px]" role="img" aria-label="Grafik VAS per sesi">
                            @foreach([0, 2, 4, 6, 8, 10] as $v)
                                <line x1="{{ $kiri }}" x2="{{ $W - 12 }}" y1="{{ $y($v) }}" y2="{{ $y($v) }}" class="stroke-slate-100" stroke-width="1" />
                                <text x="{{ $kiri - 6 }}" y="{{ $y($v) + 3 }}" text-anchor="end" class="fill-slate-400 text-[9px]">{{ $v }}</text>
                            @endforeach
                            <polyline fill="none" class="stroke-rose-400" stroke-width="1.5" points="{{ $garis('a') }}" />
                            <polyline fill="none" class="stroke-emerald-500" stroke-width="2" points="{{ $garis('b') }}" />
                            @foreach($vas as $i => $v)
                                @if($v['a'] !== null)<circle cx="{{ $x($i) }}" cy="{{ $y($v['a']) }}" r="3" class="fill-rose-400"><title>Sesi {{ $v['ke'] }} sebelum: {{ $v['a'] }}</title></circle>@endif
                                @if($v['b'] !== null)<circle cx="{{ $x($i) }}" cy="{{ $y($v['b']) }}" r="3.5" class="fill-emerald-500"><title>Sesi {{ $v['ke'] }} sesudah: {{ $v['b'] }}</title></circle>@endif
                                <text x="{{ $x($i) }}" y="{{ $H - 4 }}" text-anchor="middle" class="fill-slate-400 text-[9px]">{{ $v['ke'] }}</text>
                            @endforeach
                        </svg>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-head"><div class="card-title">Riwayat sesi</div></div>
                <div class="divide-y divide-slate-100">
                    @forelse($p->sesis->reverse() as $s)
                        @php $k = $s->kunjungan; @endphp
                        <div class="flex flex-wrap gap-4 px-5 py-4">
                            <div class="w-16 text-center"><div class="text-xs text-slate-500">Sesi</div><div class="text-2xl font-extrabold text-brand-700">{{ $s->sesi_ke }}</div></div>
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="flex flex-wrap items-center gap-2"><b>{{ $s->waktu->translatedFormat('d M Y H:i') }}</b><x-status :k="$k" /><span class="text-xs text-slate-500">{{ $s->fisioterapis?->name }}</span></div>
                                <div class="mt-1 text-slate-600">{{ $k->tindakans->map(fn ($t) => $t->tindakan->nama)->join(', ') }}</div>
                                <div class="mt-1 whitespace-pre-line">{{ $s->catatan }}</div>
                            </div>
                            <div class="text-right text-sm">
                                <div class="text-xs text-slate-500">VAS</div><div class="font-bold">{{ $s->vas_sebelum ?? '—' }} → {{ $s->vas_sesudah ?? '—' }}</div>
                                <div class="mt-1 text-xs text-slate-500">Rp {{ number_format($k->tindakans->sum('subtotal'), 0, ',', '.') }}</div>
                                @if(! $k->pembayaran && auth()->user()->hasRole('fisioterapis'))
                                    <form method="POST" action="{{ route('fisioterapi.sesi.batal', [$p, $s]) }}" onsubmit="return confirm('Batalkan sesi ini? Tagihannya ikut dihapus dari kasir.')" class="mt-1">@csrf @method('DELETE')<button class="text-xs font-semibold text-rose-600 hover:underline">Batalkan</button></form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="px-5 py-4 text-sm text-slate-400">Belum ada sesi.</p>
                    @endforelse
                    @error('sesi')<p class="error px-5 pb-3">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="space-y-6">
            @if($aktif && auth()->user()->hasRole('fisioterapis'))
                <form method="POST" action="{{ route('fisioterapi.sesi', $p) }}" class="card" x-data="{ a: @js(old('vas_sebelum')), b: @js(old('vas_sesudah')) }">
                    @csrf
                    <div class="card-head"><div class="card-title">Catat sesi {{ $p->sesis->count() + 1 }}</div></div>
                    <div class="card-body space-y-4">
                        @if($sesiHariIni)<div class="rounded-xl bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">Sesi hari ini sudah dicatat (sesi {{ $sesiHariIni->sesi_ke }}).</div>@endif
                        <div>
                            <span class="label">Modalitas / tindakan <span class="text-rose-500">*</span></span>
                            <div class="space-y-1.5">
                                @foreach($katalog as $t)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:ring-brand-300">
                                        <input type="checkbox" name="modalitas[]" value="{{ $t->id }}" class="rounded text-brand-600" @checked(in_array($t->id, $dipilih, true))><span class="flex-1">{{ $t->nama }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('modalitas')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            @foreach(['vas_sebelum' => ['VAS sebelum', 'a'], 'vas_sesudah' => ['VAS sesudah', 'b']] as $f => [$l, $m])
                                <div>
                                    <label class="label" for="f_{{ $f }}">{{ $l }}</label>
                                    <div class="flex items-center gap-2"><input id="f_{{ $f }}" type="range" min="0" max="10" name="{{ $f }}" x-model="{{ $m }}" class="flex-1 accent-brand-600">
                                        <span class="w-8 rounded bg-slate-100 py-0.5 text-center text-sm font-bold" x-text="{{ $m }} ?? '—'"></span></div>
                                </div>
                            @endforeach
                        </div>
                        <x-field name="catatan" label="Respons & progres" type="textarea" rows="3" required placeholder="mis. Nyeri berkurang setelah TENS, fleksi lumbal 50°. Edukasi posisi duduk & latihan McKenzie di rumah." />
                        <x-field name="penjamin_id" label="Cara bayar" type="select" :options="$penjamins->pluck('nama', 'id')->all()" :value="$pasien->penjamin_id" required />
                        <button class="btn btn-primary w-full">Simpan sesi &amp; kirim ke kasir</button>
                    </div>
                </form>
            @endif

            @if($aktif)
                <form method="POST" action="{{ route('fisioterapi.selesai', $p) }}" class="card">
                    @csrf
                    <div class="card-head"><div class="card-title">Evaluasi & tutup program</div></div>
                    <div class="card-body space-y-3">
                        <x-field name="status" label="Hasil" type="select" :options="['selesai' => 'Selesai (tujuan tercapai)', 'dihentikan' => 'Dihentikan']" />
                        <x-field name="vas_akhir" label="VAS akhir" type="number" min="0" max="10" :value="$p->vasTerakhir()" />
                        <x-field name="evaluasi" label="Evaluasi" type="textarea" rows="3" required placeholder="Capaian tujuan, kondisi akhir, home program / saran kontrol" />
                        <button class="btn btn-secondary w-full">Tutup program</button>
                    </div>
                </form>
            @else
                <div class="card"><div class="card-body space-y-1 text-sm">
                    <div><span class="text-slate-500">Ditutup:</span> {{ $p->selesai_at?->translatedFormat('d M Y') }}</div>
                    <div><span class="text-slate-500">VAS:</span> {{ $p->vas_awal ?? '—' }} → {{ $p->vas_akhir ?? '—' }}</div>
                    <div class="whitespace-pre-line">{{ $p->evaluasi }}</div>
                    <a href="{{ route('fisioterapi.create', ['pasien_id' => $pasien->id]) }}" class="btn btn-secondary btn-sm mt-2">Program lanjutan</a>
                </div></div>
            @endif
        </div>
    </div>
</x-layouts.app>
