<x-layouts.app :title="'RME Nasional · '.$pasien->nama">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <a href="{{ $kunjungan ? route('pemeriksaan.edit', $kunjungan) : route('rekam-medis.pasien', $pasien) }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800">
            <x-icon name="arrow-left" class="size-4" /> {{ $kunjungan ? 'Kembali ke pemeriksaan' : 'Rekam medis pasien' }}
        </a>
        @if($mode !== 'prod')
            <x-badge :color="$mode === 'simulasi' ? 'slate' : 'amber'">{{ $mode === 'simulasi' ? 'Mode simulasi — tidak terhubung ke Kemenkes' : 'Sandbox SATUSEHAT' }}</x-badge>
        @endif
    </div>

    <x-page-header title="RME Nasional (SATUSEHAT Rekam Medis)" subtitle="Lihat ringkasan riwayat medis pasien dari seluruh fasyankes: demografi, alergi, diagnosis, peresepan, tindakan, lab & radiologi." />

    <div class="card mb-6 flex flex-wrap items-center gap-5 p-5">
        <span class="grid size-12 place-items-center rounded-2xl bg-brand-50 text-lg font-extrabold text-brand-700">{{ mb_substr($pasien->nama, 0, 1) }}</span>
        <div class="min-w-0 flex-1">
            <div class="text-lg font-extrabold text-slate-800">{{ $pasien->nama }}</div>
            <div class="mt-0.5 flex flex-wrap gap-x-4 text-sm text-slate-500">
                <span>RM <b class="font-mono text-slate-700">{{ $pasien->no_rm }}</b></span>
                <span>NIK <b class="font-mono text-slate-700">{{ $pasien->nik ?: '—' }}</b></span>
                <span>ID SATUSEHAT <b class="font-mono text-slate-700">{{ $pasien->ihs_number ?: 'dicari otomatis lewat NIK' }}</b></span>
            </div>
        </div>
        <ul class="space-y-1 text-xs">
            @foreach($prasyarat as $label => $ok)
                <li class="flex items-center gap-1.5 {{ $ok === false ? 'font-semibold text-rose-600' : 'text-slate-500' }}">
                    <x-icon :name="$ok === false ? 'x' : ($ok ? 'check' : 'info')" class="size-3.5 {{ $ok ? 'text-emerald-600' : '' }}" /> {{ $label }}
                </li>
            @endforeach
        </ul>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Alur normal --}}
        <div class="card">
            <div class="card-head"><div class="card-title">Dengan persetujuan pasien</div><x-badge color="emerald">Alur normal</x-badge></div>
            <div class="card-body space-y-4">
                <ol class="list-decimal space-y-1 pl-5 text-sm text-slate-600">
                    <li>Buat tautan persetujuan.</li>
                    <li>Pasien membuka tautan di aplikasi <b>SATUSEHAT Mobile</b> (akun sudah KYC) dan menyetujui.</li>
                    <li>Klik <b>Buka RME Nasional</b>.</li>
                </ol>

                @if($berjalan)
                    <div class="rounded-xl bg-amber-50 p-4 ring-1 ring-amber-200" x-data="{ salin: false }">
                        <div class="text-sm font-bold text-amber-800">Menunggu persetujuan pasien</div>
                        <div class="mt-1 text-xs text-amber-700">Dibuat {{ $berjalan->created_at->format('H:i') }} oleh {{ $berjalan->user?->name }} · DPJP {{ $berjalan->dokter?->nama }}
                            @if($berjalan->kedaluwarsa_at) · berlaku s.d. <b>{{ $berjalan->kedaluwarsa_at->format('d/m H:i') }}</b>@endif</div>
                        @if($tautan = $berjalan->tautanPersetujuan())
                            <div class="mt-3 flex gap-2">
                                <input readonly value="{{ $tautan }}" class="input flex-1 bg-white font-mono text-xs" x-ref="url" @focus="$event.target.select()">
                                <button type="button" class="btn btn-secondary btn-sm" @click="navigator.clipboard?.writeText($refs.url.value); salin = true; setTimeout(() => salin = false, 2000)">
                                    <span x-text="salin ? 'Tersalin' : 'Salin'"></span></button>
                            </div>
                            <p class="mt-1.5 text-[11px] text-amber-700">Kirim tautan ini ke ponsel pasien (mis. WhatsApp), atau minta pasien membukanya dari SATUSEHAT Mobile.</p>
                        @endif
                        @if($berjalan->galat)<p class="mt-2 text-xs font-semibold text-rose-600">{{ $berjalan->galat }}</p>@endif
                        <form method="POST" action="{{ route('ssrme.buka', $berjalan) }}" target="_blank" class="mt-3">@csrf
                            <button class="btn btn-primary w-full"><x-icon name="shield" class="size-4" /> Pasien sudah menyetujui → Buka RME Nasional</button>
                        </form>
                    </div>
                @endif

                <form method="POST" action="{{ route('ssrme.consent', $pasien) }}" class="space-y-3">@csrf
                    <input type="hidden" name="kunjungan_id" value="{{ $kunjungan?->id }}">
                    <x-field name="dokter_id" label="Dokter penanggung jawab (DPJP)" type="select" required :value="$dpjp"
                             :options="['' => '— Pilih dokter —'] + $dokters->mapWithKeys(fn ($d) => [$d->id => $d->nama.($d->nik ? '' : ' (NIK belum diisi)')])->all()" />
                    <button class="btn {{ $berjalan ? 'btn-secondary' : 'btn-primary' }} w-full"><x-icon name="user-plus" class="size-4" /> {{ $berjalan ? 'Buat tautan persetujuan baru' : 'Buat tautan persetujuan pasien' }}</button>
                </form>
            </div>
        </div>

        {{-- Alur darurat --}}
        <div class="card ring-1 ring-rose-200">
            <div class="card-head"><div class="card-title text-rose-700">Kondisi darurat</div><x-badge color="rose">Bypass persetujuan</x-badge></div>
            <form method="POST" action="{{ route('ssrme.darurat', $pasien) }}" target="_blank" class="card-body space-y-3">@csrf
                <p class="text-sm text-slate-600">Hanya untuk keselamatan jiwa pasien yang tidak dapat memberikan persetujuan. Alasan & data pengantar/wali dicatat sebagai bukti dan tercatat di log audit.</p>
                <input type="hidden" name="kunjungan_id" value="{{ $kunjungan?->id }}">
                <x-field name="dokter_id" label="Dokter penanggung jawab (DPJP)" type="select" required :value="old('dokter_id', $dpjp)"
                         :options="['' => '— Pilih dokter —'] + $dokters->pluck('nama', 'id')->all()" />
                <x-field name="alasan" label="Alasan darurat" type="textarea" required :value="old('alasan')" placeholder="mis. Pasien tidak sadar pasca kecelakaan, perlu riwayat alergi & penyakit" />
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-field name="pengantar_nama" label="Nama pengantar / wali" required :value="old('pengantar_nama')" />
                    <x-field name="pengantar_hubungan" label="Hubungan dengan pasien" required :value="old('pengantar_hubungan')" placeholder="mis. Istri, polisi, warga" />
                </div>
                <x-field name="pengantar_telepon" label="Telepon pengantar" :value="old('pengantar_telepon')" />
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="pernyataan" value="1" class="mt-0.5 size-4 rounded border-slate-300 text-rose-600" @checked(old('pernyataan'))>
                    Saya menyatakan pasien dalam kondisi darurat dan akses ini diperlukan untuk keselamatan pasien.
                </label>
                @error('pernyataan')<p class="error">{{ $message }}</p>@enderror
                <button class="btn w-full bg-rose-600 text-white hover:bg-rose-700"><x-icon name="alert" class="size-4" /> Buka RME Nasional (darurat)</button>
            </form>
        </div>
    </div>

    <div class="card mt-6">
        <div class="card-head"><div class="card-title">Riwayat akses RME Nasional pasien ini</div></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Waktu</th><th>Jenis</th><th>Petugas · DPJP</th><th>Status</th><th>Keterangan</th></tr></thead>
                <tbody>
                    @forelse($riwayat as $a)
                        <tr>
                            <td class="whitespace-nowrap text-xs">{{ $a->created_at->format('d/m/Y H:i') }}@if($a->dibuka_at)<div class="text-slate-400">dibuka {{ $a->dibuka_at->format('H:i') }}@if($a->jumlah_dibuka > 1) ({{ $a->jumlah_dibuka }}×)@endif</div>@endif</td>
                            <td>@if($a->darurat())<x-badge color="rose">Darurat</x-badge>@else<x-badge color="sky">Persetujuan</x-badge>@endif</td>
                            <td class="text-xs">{{ $a->user?->name }}<div class="text-slate-400">{{ $a->dokter?->nama }}</div></td>
                            <td>@php [$l, $c] = \App\Models\SsrmeAkses::STATUS[$a->status] ?? [$a->status, 'slate']; @endphp<x-badge :color="$c">{{ $a->status === 'menunggu' && ! $a->masihBerlaku() ? 'Kedaluwarsa' : $l }}</x-badge></td>
                            <td class="max-w-sm text-xs text-slate-500">
                                @if($a->darurat())<div>{{ $a->alasan }}</div><div class="text-slate-400">Pengantar: {{ $a->pengantar_nama }} ({{ $a->pengantar_hubungan }})</div>@endif
                                @if($a->galat)<div class="text-rose-600">{{ $a->galat }}</div>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-sm text-slate-400">Belum pernah dibuka.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
