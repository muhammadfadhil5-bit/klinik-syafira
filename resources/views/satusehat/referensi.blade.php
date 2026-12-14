<x-layouts.app title="Pemetaan SATUSEHAT">
    <a href="{{ route('satusehat.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> SATUSEHAT</a>
    <x-page-header title="Pemetaan SATUSEHAT" subtitle="Location untuk poli dan ruang/bed rawat inap, serta NIK & IHS Number tenaga kesehatan.">
        <x-slot:actions>
            <form method="POST" action="{{ route('satusehat.referensi.sinkron') }}">@csrf
                <button class="btn btn-secondary"><x-icon name="refresh" class="size-4" /> Ambil IHS & buat Location otomatis</button>
            </form>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 rounded-xl bg-white px-4 py-3 text-sm ring-1 ring-slate-200">
        Organization ID: <b class="font-mono">{{ $client->orgId() ?: '— belum diisi di .env —' }}</b> · Mode <b>{{ $client->mode() }}</b>
    </div>

    <form method="POST" action="{{ route('satusehat.referensi') }}">
        @csrf @method('PUT')
        <div class="grid gap-6 xl:grid-cols-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Poli → Location</div></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Poli</th><th>Location ID</th></tr></thead>
                    <tbody>
                    @foreach($polis as $p)
                        <tr><td class="font-semibold">{{ $p->nama }}<div class="text-xs text-slate-400">kode {{ $p->kode }}</div></td>
                            <td><input name="lokasi[{{ $p->id }}]" value="{{ old('lokasi.'.$p->id, $p->ss_location_id) }}" class="input font-mono text-xs" placeholder="dibuat otomatis"></td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
            <div class="card">
                <div class="card-head"><div class="card-title">Dokter → Practitioner</div></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Dokter</th><th>NIK</th><th>IHS Number</th></tr></thead>
                    <tbody>
                    @foreach($dokters as $d)
                        <tr><td class="font-semibold">{{ $d->nama }}<div class="text-xs text-slate-400">{{ $d->poli->nama }}</div></td>
                            <td><input name="nik[{{ $d->id }}]" value="{{ old('nik.'.$d->id, $d->nik) }}" class="input font-mono text-xs" inputmode="numeric" maxlength="16" placeholder="16 digit">
                                @error('nik.'.$d->id)<p class="error">{{ $message }}</p>@enderror</td>
                            <td><input name="ihs[{{ $d->id }}]" value="{{ old('ihs.'.$d->id, $d->ihs_number) }}" class="input font-mono text-xs" placeholder="otomatis dari NIK"></td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        </div>
        @if(($ruangs ?? collect())->isNotEmpty())
            <div class="card mt-6">
                <div class="card-head">
                    <div class="card-title">Ruang &amp; Bed Rawat Inap → Location (Ward &amp; Bed)</div>
                    <span class="text-xs text-slate-400">Location Bed otomatis terhubung <span class="font-mono">partOf</span> ke Location Ruang</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>Ruang / Bed</th><th>Tipe</th><th>Location ID</th></tr></thead>
                        <tbody>
                        @foreach($ruangs as $r)
                            <tr class="bg-slate-50/70">
                                <td class="font-semibold text-slate-800">{{ $r->nama }}<div class="text-xs font-normal text-slate-400">kode {{ $r->kode }} · {{ $r->kelasLabel() }}</div></td>
                                <td><x-badge color="sky">Ward</x-badge></td>
                                <td><input name="lokasi_ruang[{{ $r->id }}]" value="{{ old('lokasi_ruang.'.$r->id, $r->ss_location_id) }}" class="input font-mono text-xs" placeholder="dibuat otomatis"></td>
                            </tr>
                            @foreach($r->beds as $b)
                                <tr>
                                    <td class="pl-8 font-mono text-xs font-semibold text-slate-700">↳ Bed {{ $b->kode }}</td>
                                    <td><x-badge color="slate">Bed</x-badge></td>
                                    <td><input name="lokasi_bed[{{ $b->id }}]" value="{{ old('lokasi_bed.'.$b->id, $b->ss_location_id) }}" class="input font-mono text-xs" placeholder="dibuat otomatis"></td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
        <div class="mt-6 flex justify-end"><button class="btn btn-primary"><x-icon name="check" class="size-4" /> Simpan Pemetaan</button></div>
    </form>
</x-layouts.app>
