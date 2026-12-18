@php
    $st = \App\Models\AmbulansTugas::STATUS[$t->status];
    $rp = fn ($v) => 'Rp '.number_format($v, 0, ',', '.');
@endphp
<x-layouts.app :title="'Ambulans '.$t->no_tugas">
    <a href="{{ route('ambulans.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Ambulans</a>

    <div class="card mb-6 flex flex-wrap items-center gap-4 p-5">
        <div class="min-w-48 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-extrabold text-slate-800">{{ $t->pasien->nama }}</h1>
                <x-badge :color="$st[1]">{{ $st[0] }}</x-badge>
                @if($t->darurat)<x-badge color="rose">Darurat</x-badge>@endif
            </div>
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                <span class="font-mono font-bold text-slate-700">{{ $t->no_tugas }}</span><span>{{ \App\Models\AmbulansTugas::JENIS[$t->jenis] }}</span>
                <span>RM {{ $t->pasien->no_rm }}</span><span>{{ $t->pasien->umur }}</span>
                @if($t->pemohon)<span>Pemohon {{ $t->pemohon }} @if($t->telepon)({{ $t->telepon }})@endif</span>@endif
            </div>
            <div class="mt-2 text-sm"><b>Jemput:</b> {{ $t->alamat_jemput }}</div>
            <div class="text-sm"><b>Tujuan:</b> {{ $t->tujuan }}</div>
            @if($t->kondisi)<div class="mt-1 text-sm text-rose-700"><b>Kondisi:</b> {{ $t->kondisi }}</div>@endif
        </div>
        <a href="{{ route('ambulans.cetak', $t) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</a>
    </div>

    <div class="mb-6 grid gap-3 sm:grid-cols-4">
        @foreach([['Panggilan', $t->diminta_at], ['Berangkat', $t->berangkat_at], ['Tiba di lokasi', $t->tiba_at], [$t->status === 'batal' ? 'Batal' : 'Selesai', $t->selesai_at]] as [$l, $w])
            <div @class(['rounded-xl p-3 ring-1', 'bg-white ring-slate-200' => $w, 'bg-slate-50 text-slate-400 ring-slate-100' => ! $w])>
                <div class="text-xs font-semibold">{{ $l }}</div><div class="text-lg font-bold">{{ $w?->format('H:i') ?? '—' }}</div>
            </div>
        @endforeach
    </div>
    @if($t->waktuTanggap() !== null)
        <p @class(['-mt-3 mb-6 text-sm font-semibold', 'text-rose-600' => $t->lewatTarget(), 'text-emerald-700' => ! $t->lewatTarget()])>Waktu tanggap {{ $t->waktuTanggap() }} menit @if($t->darurat)(target ≤ {{ \App\Models\AmbulansTugas::TARGET_TANGGAP }} menit)@endif</p>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Armada & kru</div></div>
                <div class="card-body grid gap-2 text-sm sm:grid-cols-2">
                    <div><span class="text-slate-500">Armada:</span> {{ $t->ambulans?->label() ?? 'Belum dipilih' }}</div>
                    <div><span class="text-slate-500">Sopir:</span> {{ $t->sopir ?? '—' }}</div>
                    <div><span class="text-slate-500">Pendamping:</span> {{ $t->pendamping?->name ?? '—' }}</div>
                    <div><span class="text-slate-500">Odometer:</span> {{ $t->km_awal ?? '—' }} → {{ $t->km_akhir ?? '—' }} @if($t->jarak() !== null)<b>({{ $t->jarak() }} km)</b>@endif</div>
                    @if($t->catatan)<div class="sm:col-span-2"><span class="text-slate-500">Catatan:</span> {{ $t->catatan }}</div>@endif
                    @if($t->alasan_batal)<div class="sm:col-span-2 text-rose-700"><span class="text-slate-500">Alasan batal:</span> {{ $t->alasan_batal }}</div>@endif
                </div>
            </div>

            @if($t->kunjungan)
                <div class="card">
                    <div class="card-head"><div class="card-title">Tagihan</div><x-status :k="$t->kunjungan" /></div>
                    <div class="card-body text-sm">
                        @foreach($t->kunjungan->tindakans as $r)
                            <div class="flex justify-between py-1"><span>{{ $r->tindakan->nama }} × {{ $r->qty }}</span><span>{{ $rp($r->subtotal) }}</span></div>
                        @endforeach
                        <div class="flex justify-between border-t border-slate-100 pt-2 font-bold"><span>Total</span><span>{{ $rp($t->kunjungan->tindakans->sum('subtotal')) }}</span></div>
                        @if(! $t->kunjungan->pembayaran && auth()->user()->hasRole('kasir'))<a href="{{ route('kasir.show', $t->kunjungan) }}" class="btn btn-primary btn-sm mt-3">Bayar di kasir</a>@endif
                    </div>
                </div>
            @elseif($t->status === 'selesai')
                <div class="card"><div class="card-body text-sm text-slate-500">Tugas ditutup tanpa tagihan (layanan sosial / gratis).</div></div>
            @endif
        </div>

        <div class="space-y-6">
            @if($t->status === 'diminta')
                <form method="POST" action="{{ route('ambulans.status', $t) }}" class="card">
                    @csrf <input type="hidden" name="aksi" value="berangkat">
                    <div class="card-head"><div class="card-title">Berangkatkan</div></div>
                    <div class="card-body space-y-3">
                        <x-field name="ambulans_id" label="Armada" type="select" :value="$t->ambulans_id" :options="$armada->mapWithKeys(fn ($a) => [$a->id => $a->label().' · '.number_format($a->odometer, 0, ',', '.').' km'])->prepend('— Pilih armada —', '')->all()" required />
                        <x-field name="km_awal" label="Odometer awal (km)" type="number" min="0" :value="$t->ambulans?->odometer" hint="Kosongkan untuk memakai odometer terakhir armada." />
                        <x-field name="sopir" label="Sopir" :value="$t->sopir" />
                        <button class="btn btn-primary w-full">Berangkat sekarang</button>
                    </div>
                </form>
            @elseif($t->status === 'berangkat')
                <form method="POST" action="{{ route('ambulans.status', $t) }}" class="card">
                    @csrf <input type="hidden" name="aksi" value="tiba">
                    <div class="card-body"><button class="btn btn-primary w-full">Tiba di lokasi jemput</button></div>
                </form>
            @endif

            @if(in_array($t->status, ['berangkat', 'tiba'], true))
                <form method="POST" action="{{ route('ambulans.selesai', $t) }}" class="card" x-data="{ km: @js(old('km_akhir')), gratis: @js((bool) old('gratis')) }">
                    @csrf
                    <div class="card-head"><div class="card-title">Selesai & tagihan</div></div>
                    <div class="card-body space-y-3">
                        <x-field name="km_akhir" label="Odometer akhir (km)" type="number" :min="$t->km_awal" required x-model.number="km" />
                        @php $awal = (int) $t->km_awal; @endphp
                        <div class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600" x-show="km >= {{ $awal }}" x-cloak>
                            Jarak <b x-text="km - {{ $awal }}"></b> km · perkiraan tarif umum
                            <b x-text="'Rp ' + ({{ $estimasi['dasar'] }} + Math.max(0, km - {{ $awal }} - {{ $estimasi['km_gratis'] }}) * {{ $estimasi['per_km'] }}).toLocaleString('id-ID')"></b>
                            <div class="text-slate-400">Tarif dasar termasuk {{ $estimasi['km_gratis'] }} km pertama; harga akhir mengikuti penjamin.</div>
                        </div>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="gratis" value="1" x-model="gratis" class="rounded text-brand-600"> Tanpa tagihan (layanan sosial)</label>
                        <div x-show="!gratis" class="space-y-3">
                            <x-field name="penjamin_id" label="Cara bayar" type="select" :options="$penjamins->pluck('nama', 'id')->all()" :value="$t->pasien->penjamin_id" />
                            <x-field name="dokter_id" label="Dokter penanggung jawab" type="select" :options="$dokters->pluck('nama', 'id')->prepend('— Pilih —', '')->all()" />
                        </div>
                        <x-field name="catatan" label="Catatan perjalanan" type="textarea" rows="2" />
                        <button class="btn btn-primary w-full">Tutup tugas</button>
                    </div>
                </form>
            @endif

            @if($t->aktif())
                <form method="POST" action="{{ route('ambulans.batal', $t) }}" class="card" onsubmit="return confirm('Batalkan tugas ini?')">
                    @csrf
                    <div class="card-body space-y-2">
                        <x-field name="alasan_batal" label="Batalkan tugas" placeholder="Alasan, mis. pasien sudah dibawa keluarga" />
                        <button class="btn btn-secondary w-full text-rose-600">Batalkan</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-layouts.app>
