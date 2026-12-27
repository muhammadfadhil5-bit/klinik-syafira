<x-layouts.app :title="'Rawat Inap '.$ri->pasien->nama" :hideErrors="true">
    @php
        $u = auth()->user(); $p = $ri->pasien; $aktif = $ri->aktif();
        $sisa = $rincian['total'] - $rincian['deposit'];
        $isDpjp = $ri->dokter->user_id === $u->id || $u->role === 'admin';
    @endphp
    <x-page-header :title="$p->nama" :subtitle="$ri->no_ranap.' · RM '.$p->no_rm.' · '.$p->jenis_kelamin.', '.$p->umur.' · '.$ri->penjamin->nama">
        <x-slot:actions>
            <x-badge :color="\App\Models\RawatInap::STATUS[$ri->status][1]">{{ \App\Models\RawatInap::STATUS[$ri->status][0] }}</x-badge>
            @if(! $aktif && $ri->status !== 'batal' && $u->hasRole('perawat', 'bidan', 'dokter'))<a href="{{ route('rawat-inap.resume', $ri) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Resume Pulang</a>@endif
            @if($ri->status === 'lunas' && $u->hasRole('kasir'))<a href="{{ route('rawat-inap.invoice', $ri) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Kwitansi</a>@endif
            <a href="{{ route('rawat-inap.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Daftar</a>
        </x-slot:actions>
    </x-page-header>

    @if($errors->any())<div class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700 ring-1 ring-rose-200">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @if($p->alergi_lengkap)<div class="mb-4 flex items-center gap-2 rounded-xl bg-rose-50 px-4 py-2 text-sm font-semibold text-rose-700 ring-1 ring-rose-200"><x-icon name="alert" class="size-4" /> Alergi: {{ $p->alergi_lengkap }}</div>@endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Tempat tidur" :value="$ri->bed?->kode ?? '—'" icon="layers" color="sky" :sub="$ri->bed ? $ri->bed->ruang->nama.' · '.$ri->bed->ruang->kelasLabel() : null" />
        <x-stat label="DPJP" :value="$ri->dokter->nama" icon="stethoscope" color="violet" :sub="'Diagnosa masuk: '.\Illuminate\Support\Str::limit($ri->diagnosa_masuk, 40)" />
        <x-stat label="Lama rawat" :value="$ri->lamaRawat().' hari'" icon="calendar" color="amber" :sub="'Masuk '.$ri->masuk_at->translatedFormat('d M Y H:i').($ri->keluar_at ? ' · keluar '.$ri->keluar_at->translatedFormat('d M H:i') : '')" />
        <x-stat label="Tagihan berjalan" :value="rp($rincian['total'])" icon="wallet" color="emerald" :sub="'Deposit '.rp($rincian['deposit'])" />
    </div>

    @if($ri->status !== 'batal' && \App\Models\Outlet::aktif()->modul('satusehat'))
        @php
            $ssKey = $ri->ss_status ?? 'belum';
            [$ssLbl, $ssClr] = \App\Services\SatuSehat\SatuSehatRawatInap::STATUS[$ssKey] ?? [$ssKey, 'slate'];
            $ssRingkas = \App\Services\SatuSehat\SatuSehatRawatInap::ringkas($ri->ss_resources);
        @endphp
        <div class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl bg-white px-5 py-3.5 text-sm ring-1 ring-slate-200/80">
            <div class="flex items-center gap-2 font-semibold text-slate-800">
                <x-icon name="layers" class="size-4 text-brand-600" />
                SATUSEHAT
            </div>
            <x-badge :color="$ssClr">{{ $ssLbl }}</x-badge>
            @if($ri->ss_encounter_id)
                <span class="font-mono text-xs text-slate-500" title="Encounter ID: {{ $ri->ss_encounter_id }}">ENC {{ \Illuminate\Support\Str::limit($ri->ss_encounter_id, 13) }}</span>
            @endif
            @if($ssRingkas)
                <span class="text-xs text-slate-500">
                    @foreach($ssRingkas as $n => $j){{ $j }} {{ $n }}@if(! $loop->last) · @endif @endforeach
                </span>
            @endif
            @if($ri->ss_synced_at)
                <span class="text-xs text-slate-400">Sinkron {{ $ri->ss_synced_at->translatedFormat('d M H:i') }}</span>
            @endif
            <div class="ml-auto flex flex-wrap items-center gap-2">
                @if($u->hasRole('perawat', 'bidan', 'dokter'))
                    <a href="{{ route('satusehat.index') }}" class="btn btn-ghost btn-sm">Log SATUSEHAT</a>
                    @if($ri->ss_status !== 'terkirim')
                        <form method="POST" action="{{ route('rawat-inap.satusehat', $ri) }}">
                            @csrf
                            <button class="btn btn-secondary btn-sm">
                                <x-icon name="refresh" class="size-4" /> {{ $ri->ss_encounter_id ? 'Sinkron SATUSEHAT' : 'Kirim ke SATUSEHAT' }}
                            </button>
                        </form>
                    @endif
                @endif
            </div>
            @if($ri->ss_error)
                <div @class(['w-full text-xs', 'text-amber-700' => $ri->ss_status === 'sebagian', 'text-rose-600' => $ri->ss_status !== 'sebagian'])>{{ $ri->ss_error }}</div>
            @endif
        </div>
    @endif

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach(['cppt' => 'CPPT & Tanda Vital', 'tagihan' => 'Order & Tagihan', 'kamar' => 'Kamar & Deposit', 'pulang' => $aktif ? 'Pulangkan' : 'Resume Pulang'] as $k => $l)
            <a href="{{ route('rawat-inap.show', [$ri, 'tab' => $k]) }}" @class(['btn btn-sm', 'btn-primary' => $tab === $k, 'btn-secondary' => $tab !== $k])>{{ $l }}</a>
        @endforeach
    </div>

    {{-- ===================== CPPT ===================== --}}
    @if($tab === 'cppt')
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_400px]">
            <div class="space-y-6">
                @if($vital->count() > 1)
                    <div class="card"><div class="card-head"><div class="card-title">Grafik tanda vital</div></div>
                        <div class="card-body"><div class="h-56"><canvas id="vitalChart"></canvas></div></div></div>
                @endif
                <div class="card">
                    <div class="card-head"><div class="card-title">Catatan Perkembangan Pasien Terintegrasi</div><span class="text-xs text-slate-500">{{ $ri->cppts->count() }} catatan</span></div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($ri->cppts as $c)
                            <li class="px-5 py-4">
                                <div class="flex flex-wrap items-center gap-2 text-sm">
                                    <span class="font-semibold text-slate-800">{{ $c->waktu->translatedFormat('d M Y H:i') }}</span>
                                    <x-badge :color="$c->profesi === 'dokter' ? 'violet' : 'brand'">{{ \App\Models\RawatInap::PROFESI[$c->profesi] }}</x-badge>
                                    <span class="text-slate-500">{{ $c->user?->name }}</span>
                                    @if(($ews = $c->skorEws()) !== null)<x-badge :color="$c->ewsWarna()">EWS {{ $ews }}</x-badge>@endif
                                    <span class="ml-auto">
                                        @if($c->verifikasi_dpjp_at)<x-badge color="emerald">✓ DPJP {{ $c->verifikasi_dpjp_at->translatedFormat('d M H:i') }}</x-badge>
                                        @elseif($c->profesi !== 'dokter' && $isDpjp && $u->hasRole('dokter'))
                                            <form method="POST" action="{{ route('rawat-inap.cppt.verifikasi', [$ri, $c]) }}" class="inline"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>@csrf<button class="btn btn-ghost btn-sm">Verifikasi DPJP</button></fieldset></form>
                                        @endif
                                    </span>
                                </div>
                                @if($c->tekanan_darah || $c->nadi || $c->suhu)
                                    <div class="mt-2 flex flex-wrap gap-3 text-xs text-slate-600">
                                        @foreach(['TD' => $c->tekanan_darah, 'Nadi' => $c->nadi, 'Suhu' => $c->suhu ? $c->suhu.'°C' : null, 'RR' => $c->respirasi, 'SpO₂' => $c->spo2 ? $c->spo2.'%' : null] as $l => $v)
                                            @if($v)<span class="rounded-md bg-slate-100 px-2 py-0.5"><b>{{ $l }}</b> {{ $v }}</span>@endif
                                        @endforeach
                                    </div>
                                @endif
                                <dl class="mt-2 grid gap-1 text-sm">
                                    @foreach(['S' => $c->subjektif, 'O' => $c->objektif, 'A' => $c->asesmen, 'P' => $c->plan, 'Instruksi' => $c->instruksi] as $l => $v)
                                        @if($v)<div class="flex gap-2"><dt class="w-16 shrink-0 font-bold text-brand-700">{{ $l }}</dt><dd class="whitespace-pre-line">{{ $v }}</dd></div>@endif
                                    @endforeach
                                </dl>
                            </li>
                        @empty
                            <li><x-empty icon="file" text="Belum ada CPPT." /></li>
                        @endforelse
                    </ul>
                </div>
            </div>
            @if($aktif && $u->hasRole('perawat', 'bidan', 'dokter'))
                <form method="POST" action="{{ route('rawat-inap.cppt', $ri) }}" class="card self-start"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>@csrf
                    <div class="card-head"><div class="card-title">Tambah CPPT</div></div>
                    <div class="card-body grid gap-3">
                        <div class="grid grid-cols-2 gap-3">
                            <x-field name="profesi" label="Profesi" type="select" :options="\App\Models\RawatInap::PROFESI" :value="array_key_exists($u->role, \App\Models\RawatInap::PROFESI) ? $u->role : 'perawat'" />
                            <x-field name="waktu" label="Waktu" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" />
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <x-field name="tekanan_darah" label="TD" placeholder="120/80" />
                            <x-field name="nadi" label="Nadi" type="number" />
                            <x-field name="suhu" label="Suhu" type="number" step="0.1" />
                            <x-field name="respirasi" label="RR" type="number" />
                            <x-field name="spo2" label="SpO₂" type="number" />
                        </div>
                        <x-field name="subjektif" label="S — Subjektif" type="textarea" />
                        <x-field name="objektif" label="O — Objektif" type="textarea" />
                        <x-field name="asesmen" label="A — Asesmen" type="textarea" />
                        <x-field name="plan" label="P — Plan" type="textarea" />
                        <x-field name="instruksi" label="Instruksi (PPA)" type="textarea" placeholder="Instruksi dokter untuk perawat/farmasi" />
                        <button class="btn btn-primary justify-center">Simpan CPPT</button>
                    </div>
                </fieldset></form>
            @endif
        </div>
        @if($vital->count() > 1)
            @push('scripts')
            <script>
            window.addEventListener('load', () => {
                const v = @js($vital->map(fn ($c) => ['t' => $c->waktu->format('d/m H:i'), 'nadi' => $c->nadi, 'suhu' => $c->suhu,
                    'sis' => $c->tekanan_darah ? (int) explode('/', $c->tekanan_darah)[0] : null]));
                new Chart(document.getElementById('vitalChart'), {
                    type: 'line',
                    data: { labels: v.map(x => x.t), datasets: [
                        { label: 'Nadi', data: v.map(x => x.nadi), borderColor: '#e11d48', yAxisID: 'y', tension: .3, spanGaps: true },
                        { label: 'Sistolik', data: v.map(x => x.sis), borderColor: '#7c3aed', yAxisID: 'y', tension: .3, spanGaps: true },
                        { label: 'Suhu °C', data: v.map(x => x.suhu), borderColor: '#0d9488', yAxisID: 'y1', tension: .3, spanGaps: true },
                    ] },
                    options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                        scales: { y: { position: 'left', suggestedMin: 50, suggestedMax: 160 }, y1: { position: 'right', suggestedMin: 35, suggestedMax: 40, grid: { display: false } } } },
                });
            });
            </script>
            @endpush
        @endif
    @endif

    {{-- ===================== ORDER & TAGIHAN ===================== --}}
    @if($tab === 'tagihan')
        @php
            $belumLunas = in_array($ri->status, ['dirawat', 'pulang'], true);
            $bolehTambahOrder = ($aktif && $u->hasRole('perawat', 'bidan', 'dokter')) || ($belumLunas && $u->hasRole('apoteker', 'kasir'));
            $hanyaObat = $u->role === 'apoteker';
            $jenisOrder = $hanyaObat ? ['obat' => 'Obat'] : ['obat' => 'Obat', 'tindakan' => 'Tindakan', 'visite' => 'Visite', 'lain' => 'Lain'];
        @endphp
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]" x-data="{ revItem: null, bukaRev(item) { this.revItem = { ...item, alasan: '' }; } }">
            <div class="space-y-6">
                <div class="card overflow-x-auto">
                    <div class="card-head"><div class="card-title">Rincian tagihan {{ $aktif ? 'berjalan' : '' }}</div></div>
                    <table class="table">
                        <thead><tr><th>Tanggal</th><th>Uraian</th><th class="text-right">Qty</th><th class="text-right">Harga</th><th class="text-right">Subtotal</th><th></th></tr></thead>
                        <tbody>
                        @foreach($rincian['kamar'] as $k)
                            <tr><td>{{ $k['mulai']->translatedFormat('d M') }}</td><td>{{ $k['uraian'] }} <x-badge>Kamar</x-badge></td><td class="text-right">{{ $k['hari'] }} hari</td>
                                <td class="text-right">{{ rp($k['tarif']) }}</td><td class="text-right">{{ rp($k['subtotal']) }}</td><td></td></tr>
                        @endforeach
                        @foreach($rincian['items'] as $t)
                            @php
                                $bolehUbahItem = ($aktif && $u->hasRole('perawat', 'bidan', 'dokter'))
                                    || ($belumLunas && $u->hasRole('kasir'))
                                    || ($belumLunas && $u->role === 'apoteker' && $t->jenis === 'obat');
                            @endphp
                            <tr><td>{{ $t->tanggal->translatedFormat('d M') }}</td><td>{{ $t->uraian }} <x-badge :color="['visite' => 'violet', 'tindakan' => 'sky', 'obat' => 'emerald', 'lain' => 'slate'][$t->jenis]">{{ \App\Models\RanapTagihan::JENIS[$t->jenis] }}</x-badge></td>
                                <td class="text-right">{{ rtrim(rtrim(number_format($t->qty, 2, ',', '.'), '0'), ',') }}</td><td class="text-right">{{ rp($t->harga) }}</td><td class="text-right">{{ rp($t->subtotal) }}</td>
                                <td class="text-right">@if($bolehUbahItem)
                                    <div class="inline-flex items-center gap-2">
                                        <button type="button" @click='bukaRev({{ json_encode(["id" => $t->id, "jenis" => $t->jenis, "uraian" => $t->uraian, "qty" => (float) $t->qty, "harga" => (float) $t->harga]) }})' class="text-slate-400 hover:text-brand-700" title="Revisi item"><x-icon name="edit" class="size-4" /></button>
                                        <form method="POST" action="{{ route('rawat-inap.order.hapus', [$ri, $t]) }}" onsubmit="return confirm('Hapus item ini?')">@csrf @method('DELETE')<button class="text-slate-400 hover:text-rose-600" title="Hapus item"><x-icon name="trash" class="size-4" /></button></form>
                                    </div>@endif</td></tr>
                        @endforeach
                        </tbody>
                        <tfoot class="text-sm">
                            @foreach($rincian['per_jenis'] as $j => $n)@if($n > 0)<tr><td colspan="4" class="px-4 py-1 text-right text-slate-500">{{ \App\Models\RanapTagihan::JENIS[$j] }}</td><td class="px-4 py-1 text-right">{{ rp($n) }}</td><td></td></tr>@endif @endforeach
                            <tr class="font-extrabold"><td colspan="4" class="px-4 py-2 text-right">Total</td><td class="px-4 py-2 text-right">{{ rp($rincian['total']) }}</td><td></td></tr>
                            <tr><td colspan="4" class="px-4 py-1 text-right text-slate-500">Deposit</td><td class="px-4 py-1 text-right">-{{ rp($rincian['deposit']) }}</td><td></td></tr>
                            <tr class="font-bold"><td colspan="4" class="px-4 py-2 text-right">{{ $sisa >= 0 ? 'Sisa tagihan' : 'Kelebihan deposit' }}</td><td class="px-4 py-2 text-right">{{ rp(abs($sisa)) }}</td><td></td></tr>
                        </tfoot>
                    </table>
                </div>

                @if($ri->revisis->isNotEmpty())
                    <div class="card">
                        <div class="card-head"><div class="card-title">Riwayat revisi tagihan</div><span class="text-xs text-slate-400">{{ $ri->revisis->count() }} catatan</span></div>
                        <ul class="divide-y divide-slate-100 text-sm">
                            @foreach($ri->revisis as $rev)
                                <li class="px-5 py-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-badge color="amber">{{ $rev->bagianLabel() }}</x-badge>
                                        <span class="font-semibold text-slate-700">{{ $rev->user?->name }}</span>
                                        <span class="ml-auto text-xs text-slate-400">{{ $rev->created_at->translatedFormat('d M Y H:i') }}</span>
                                    </div>
                                    <div class="mt-1 text-slate-600">{{ $rev->alasan }}</div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <div class="space-y-6">
                @if($bolehTambahOrder)
                    <form method="POST" action="{{ route('rawat-inap.order', $ri) }}" class="card" x-data="{ jenis: @js($hanyaObat ? 'obat' : old('jenis', 'obat')) }">@csrf
                        <div class="card-head"><div class="card-title">{{ $hanyaObat ? 'Order / tambah obat' : 'Order / tambah tagihan' }}</div></div>
                        <div class="card-body grid gap-3">
                            @if($hanyaObat)
                                <input type="hidden" name="jenis" value="obat">
                            @else
                                <div class="grid grid-cols-4 gap-1">
                                    @foreach($jenisOrder as $v => $l)
                                        <label class="cursor-pointer rounded-lg py-1.5 text-center text-xs font-semibold ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:text-brand-700 has-checked:ring-brand-400">
                                            <input type="radio" name="jenis" value="{{ $v }}" x-model="jenis" class="sr-only">{{ $l }}</label>
                                    @endforeach
                                </div>
                            @endif
                            <x-field name="tanggal" label="Tanggal" type="date" :value="today()->format('Y-m-d')" />
                            <div x-show="jenis==='obat'"><x-field name="obat_id" label="Obat" type="select" :options="['' => '— pilih —'] + \App\Models\Obat::active()->where('stok', '>', 0)->orderBy('nama')->get()->mapWithKeys(fn ($o) => [$o->id => $o->nama.' — stok '.$o->stok.' '.$o->satuan])->all()" /></div>
                            @unless($hanyaObat)
                                <div x-show="jenis==='tindakan'" x-cloak><x-field name="tindakan_id" label="Tindakan" type="select" :options="['' => '— pilih —'] + \App\Models\Tindakan::active()->orderBy('nama')->get()->mapWithKeys(fn ($t) => [$t->id => $t->nama.' — '.rp($t->tarif)])->all()" />
                                    <div class="mt-3"><x-field name="dokter_tindakan_id" label="Dokter pelaksana" type="select" :value="$ri->dokter_id" :options="\App\Models\Dokter::active()->orderBy('nama')->pluck('nama', 'id')->all()" hint="Penerima jasa medis tindakan" /></div></div>
                                <div x-show="jenis==='visite'" x-cloak><x-field name="dokter_id" label="Dokter visite" type="select" :value="$ri->dokter_id" :options="['' => '— pilih —'] + \App\Models\Dokter::active()->orderBy('nama')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nama.' — '.rp($d->tarif_konsul)])->all()" /></div>
                                <div x-show="jenis==='lain'" x-cloak class="grid gap-3"><x-field name="uraian" label="Uraian" placeholder="mis. Oksigen, makan pendamping" /><x-field name="harga" label="Harga satuan" type="number" min="0" /></div>
                            @endunless
                            <x-field name="qty" label="Jumlah" type="number" step="0.5" min="0.5" value="1" />
                            <button class="btn btn-primary justify-center">Tambahkan</button>
                            <p class="text-xs text-slate-500">Obat langsung mengurangi stok outlet (depo rawat inap) dan tercatat sebagai HPP.</p>
                        </div>
                    </form>
                @endif

                <div x-show="revItem" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @keydown.escape.window="revItem=null">
                    <form method="POST" :action="revItem ? '{{ url('rawat-inap/'.$ri->id.'/order') }}/' + revItem.id : '#'" class="card w-full max-w-md" @click.outside="revItem=null">
                        @csrf @method('PUT')
                        <div class="card-head"><div class="card-title">Revisi Item Tagihan</div><button type="button" @click="revItem=null" class="text-slate-400"><x-icon name="x" class="size-5" /></button></div>
                        <div class="card-body space-y-3">
                            <template x-if="revItem">
                                <div class="space-y-3">
                                    <template x-if="revItem.jenis === 'lain'">
                                        <div><label class="label">Uraian</label><input name="uraian" x-model="revItem.uraian" class="input" required></div>
                                    </template>
                                    <template x-if="revItem.jenis !== 'lain'">
                                        <div class="rounded-xl bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-800" x-text="revItem.uraian"></div>
                                    </template>
                                    <div class="grid grid-cols-2 gap-3">
                                        <div><label class="label">Jumlah</label><input type="number" :step="revItem.jenis === 'obat' ? '1' : '0.5'" :min="revItem.jenis === 'obat' ? '1' : '0.5'" name="qty" x-model.number="revItem.qty" class="input" required></div>
                                        @unless($hanyaObat)
                                            <div><label class="label">Harga satuan</label><input type="number" min="0" name="harga" x-model.number="revItem.harga" class="input" required></div>
                                        @endunless
                                    </div>
                                    <div><label class="label">Alasan revisi</label><input name="alasan" x-model="revItem.alasan" class="input" placeholder="mis. Retur sebagian obat / koreksi tarif" required></div>
                                </div>
                            </template>
                        </div>
                        <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
                            <button type="button" @click="revItem=null" class="btn btn-secondary">Batal</button>
                            <button class="btn btn-primary">Simpan Revisi</button>
                        </div>
                    </form>
                </div>

                @if($ri->status === 'pulang' && $u->hasRole('kasir'))
                    <form method="POST" action="{{ route('rawat-inap.lunasi', $ri) }}" class="card" x-data="{ diskon: 0, tanggung: {{ \App\Services\Tarif::tanggungan($ri->penjamin, $rincian['total']) }} }">@csrf
                        <div class="card-head"><div class="card-title">Pelunasan</div></div>
                        <div class="card-body grid gap-3 text-sm">
                            <div class="flex justify-between"><span>Total tagihan</span><b>{{ rp($rincian['total']) }}</b></div>
                            <x-field name="diskon" label="Diskon" type="number" min="0" x-model.number="diskon" />
                            <x-field name="ditanggung_penjamin" label="Ditanggung {{ $ri->penjamin->nama }}" type="number" min="0" x-model.number="tanggung" />
                            <div class="flex justify-between"><span>Deposit</span><span>-{{ rp($rincian['deposit']) }}</span></div>
                            <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-extrabold">
                                <span x-text="({{ $rincian['total'] - $rincian['deposit'] }} - diskon - tanggung) >= 0 ? 'Dibayar pasien' : 'Dikembalikan ke pasien'"></span>
                                <span x-text="rupiah(Math.abs({{ $rincian['total'] - $rincian['deposit'] }} - diskon - tanggung))"></span></div>
                            <x-field name="metode" label="Metode" type="select" :options="collect(\App\Models\Pembayaran::METODE)->except('penjamin')->all()" />
                            <button class="btn btn-primary justify-center">Simpan Pelunasan</button>
                        </div>
                    </form>
                @endif
                @if($ri->status === 'lunas')
                    <div class="card"><div class="card-body space-y-2 text-sm">
                        <div class="flex justify-between"><span class="text-slate-500">Invoice</span><span class="font-mono">{{ $ri->no_invoice }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Ditanggung penjamin</span><span>{{ rp($ri->ditanggung_penjamin) }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Deposit dipakai</span><span>{{ rp($ri->deposit_dipakai) }}</span></div>
                        <div class="flex justify-between font-bold"><span>{{ $ri->dibayar >= 0 ? 'Dibayar' : 'Dikembalikan' }}</span><span>{{ rp(abs($ri->dibayar)) }}</span></div>
                        <div class="text-xs text-slate-500">Lunas {{ $ri->lunas_at->translatedFormat('d M Y H:i') }} · {{ $ri->kasir?->name }}</div>
                    </div></div>
                @endif
            </div>
        </div>
    @endif

    {{-- ===================== KAMAR & DEPOSIT ===================== --}}
    @if($tab === 'kamar')
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Riwayat kamar</div></div>
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach($ri->kamars as $k)
                        <li class="px-5 py-3"><div class="flex justify-between"><b>{{ $k->bed->label() }}</b><span>{{ rp($k->tarif_harian) }}/hari</span></div>
                            <div class="text-xs text-slate-500">{{ $k->mulai->translatedFormat('d M H:i') }} – {{ $k->selesai?->translatedFormat('d M H:i') ?? 'sekarang' }} · {{ \App\Models\Ruang::KELAS[$k->kelas] ?? $k->kelas }} · {{ $k->alasan }}</div></li>
                    @endforeach
                </ul>
                @if($aktif && $u->hasRole('pendaftaran', 'perawat', 'dokter'))
                    <form method="POST" action="{{ route('rawat-inap.pindah', $ri) }}" class="grid gap-3 border-t border-slate-100 p-5">@csrf
                        <x-field name="bed_id" label="Pindah ke bed" type="select" :options="['' => '— pilih bed kosong —'] + $bedKosong->mapWithKeys(fn ($b) => [$b->id => $b->label().' — '.$b->ruang->kelasLabel().' '.rp($b->ruang->tarif_harian)])->all()" />
                        <x-field name="alasan" label="Alasan" placeholder="mis. Naik kelas atas permintaan keluarga" />
                        <button class="btn btn-secondary justify-center">Pindahkan</button>
                    </form>
                    @if($ri->deposits->isEmpty() && $rincian['items']->isEmpty() && $ri->masuk_at->gt(now()->subDay()))
                        <form method="POST" action="{{ route('rawat-inap.batal', $ri) }}" class="border-t border-slate-100 px-5 py-3" onsubmit="return confirm('Batalkan admisi?')">@csrf<button class="btn btn-ghost btn-sm text-rose-600">Batalkan admisi</button></form>
                    @endif
                @endif
            </div>
            <div class="card">
                <div class="card-head"><div class="card-title">Deposit</div><b>{{ rp($rincian['deposit']) }}</b></div>
                <ul class="divide-y divide-slate-100 text-sm">
                    @forelse($ri->deposits as $d)<li class="flex justify-between px-5 py-3"><span>{{ $d->tanggal->translatedFormat('d M Y H:i') }} · {{ strtoupper($d->metode) }}<span class="block text-xs text-slate-400">{{ $d->user?->name }}</span></span><b>{{ rp($d->jumlah) }}</b></li>
                    @empty<li class="px-5 py-4 text-slate-400">Belum ada deposit.</li>@endforelse
                </ul>
                @if(in_array($ri->status, ['dirawat', 'pulang'], true) && $u->hasRole('kasir'))
                    <form method="POST" action="{{ route('rawat-inap.deposit', $ri) }}" class="grid grid-cols-2 gap-3 border-t border-slate-100 p-5">@csrf
                        <x-field name="jumlah" label="Jumlah" type="number" min="1000" />
                        <x-field name="metode" label="Metode" type="select" :options="['tunai' => 'Tunai', 'debit' => 'Debit', 'qris' => 'QRIS', 'transfer' => 'Transfer']" />
                        <button class="btn btn-primary col-span-2 justify-center">Terima Deposit</button>
                    </form>
                @endif
                @if($ri->diet || $ri->catatan_admisi)<div class="border-t border-slate-100 px-5 py-3 text-sm"><b>Diet:</b> {{ $ri->diet ?? '—' }}<br><b>Catatan admisi:</b> {{ $ri->catatan_admisi ?? '—' }}</div>@endif
            </div>
        </div>
    @endif

    {{-- ===================== PULANG ===================== --}}
    @if($tab === 'pulang')
        @if($aktif)
            @if($u->hasRole('dokter'))
                <form method="POST" action="{{ route('rawat-inap.pulang', $ri) }}" class="card max-w-3xl" onsubmit="return confirm('Pulangkan pasien? Data klinis akan dikunci dan tagihan diteruskan ke kasir.')"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>@csrf
                    <div class="card-head"><div class="card-title">Pemulangan & resume medis</div></div>
                    <div class="card-body grid gap-4 sm:grid-cols-2">
                        <x-field name="cara_pulang" label="Cara pulang" type="select" :options="\App\Models\RawatInap::CARA_PULANG" required />
                        <x-field name="icd10_id" label="Diagnosa utama (ICD-10)" type="select" required :options="['' => '— pilih —'] + \App\Models\Icd10::orderBy('kode')->get()->mapWithKeys(fn ($i) => [$i->id => $i->kode.' — '.$i->nama])->all()" />
                        <x-field name="resume" label="Ringkasan perawatan" type="textarea" required class="sm:col-span-2" placeholder="Anamnesis singkat, pemeriksaan penting, terapi, kondisi saat pulang" />
                        <x-field name="obat_pulang" label="Obat pulang" type="textarea" />
                        <x-field name="instruksi_pulang" label="Instruksi / edukasi" type="textarea" />
                        <x-field name="tanggal_kontrol" label="Tanggal kontrol" type="date" :min="today()->addDay()->format('Y-m-d')" />
                    </div>
                    <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary">Pulangkan Pasien</button></div>
                </fieldset></form>
            @else
                <div class="card"><x-empty icon="info" text="Pemulangan dilakukan oleh dokter (DPJP)." /></div>
            @endif
        @elseif($ri->status !== 'batal')
            <div class="card max-w-3xl"><div class="card-body space-y-3 text-sm">
                <div><b>Cara pulang:</b> {{ \App\Models\RawatInap::CARA_PULANG[$ri->cara_pulang] ?? '—' }}</div>
                <div><b>Diagnosa utama:</b> {{ $ri->diagnosaAkhir?->kode }} {{ $ri->diagnosaAkhir?->nama }}</div>
                <div><b>Ringkasan:</b><div class="whitespace-pre-line">{{ $ri->resume }}</div></div>
                @if($ri->obat_pulang)<div><b>Obat pulang:</b><div class="whitespace-pre-line">{{ $ri->obat_pulang }}</div></div>@endif
                @if($ri->instruksi_pulang)<div><b>Instruksi:</b><div class="whitespace-pre-line">{{ $ri->instruksi_pulang }}</div></div>@endif
                @if($ri->tanggal_kontrol)<div><b>Kontrol:</b> {{ $ri->tanggal_kontrol->translatedFormat('l, d F Y') }}</div>@endif
            </div></div>
        @endif
    @endif
</x-layouts.app>
