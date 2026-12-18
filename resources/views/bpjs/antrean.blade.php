<x-layouts.app title="Antrean Online">
    <x-page-header title="Antrean Online — Mobile JKN" subtitle="Booking antrean dari aplikasi Mobile JKN dan pelaporan antrean loket ke BPJS.">
        <x-slot:actions><a href="{{ route('bpjs.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Bridging BPJS</a></x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-head"><div class="card-title">Web service faskes (dipanggil Mobile JKN)</div>
                <x-badge :color="$wsSiap ? 'emerald' : 'amber'">{{ $wsSiap ? 'Siap' : 'Belum dikonfigurasi' }}</x-badge></div>
            <div class="card-body space-y-3 text-sm">
                <div class="flex flex-wrap items-center gap-2"><span class="text-slate-500">Base URL:</span>
                    <code class="rounded-lg bg-slate-100 px-2 py-1 font-mono text-xs" x-data x-ref="u">{{ $wsUrl }}</code>
                    <button type="button" class="btn btn-ghost btn-sm" onclick="navigator.clipboard.writeText(@js($wsUrl))">Salin</button></div>
                <div class="overflow-x-auto"><table class="w-full text-xs">
                    <tbody class="divide-y divide-slate-100">
                    @foreach([['GET', '/auth', 'Token (header x-username, x-password)'], ['GET', '/antrean/status/{kodepoli}/{tanggalperiksa}', 'Status antrean per dokter'],
                              ['POST', '/antrean', 'Ambil antrean'], ['GET', '/antrean/sisapeserta/{nomorkartu}/{kodepoli}/{tanggalperiksa}', 'Sisa antrean peserta'],
                              ['PUT', '/antrean/batal', 'Batal antrean'], ['POST', '/peserta', 'Registrasi pasien baru']] as [$m, $e, $d])
                        <tr><td class="w-14 py-1.5 font-mono font-bold text-brand-700">{{ $m }}</td><td class="py-1.5 font-mono">{{ $e }}</td><td class="py-1.5 text-slate-500">{{ $d }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
                @unless($wsSiap)
                    <p class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200">Isi <code>JKN_WS_USERNAME</code> dan <code>JKN_WS_PASSWORD</code> di <code>.env</code>, lalu daftarkan base URL + kredensial tersebut ke BPJS. URL harus HTTPS dan dapat diakses dari internet.</p>
                @endunless
            </div>
        </div>
        <div class="card">
            <div class="card-head"><div class="card-title">Booking mendatang</div></div>
            <div class="divide-y divide-slate-100">
                @forelse($mendatang as $m)
                    <div class="flex justify-between px-5 py-2.5 text-sm"><span>{{ $m->tanggal->translatedFormat('D, d M') }} · {{ $m->poli->nama }}</span><b>{{ $m->n }}</b></div>
                @empty
                    <p class="px-5 py-4 text-sm text-slate-400">Belum ada booking untuk hari berikutnya.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="card mb-6">
        <div class="card-head"><div class="card-title">Jadwal yang ditampilkan di Mobile JKN</div><a href="{{ route('master.index', 'dokter') }}" class="text-xs font-semibold text-brand-600 hover:underline">Ubah di Data Master →</a></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Dokter</th><th>Poli</th><th>Kode Poli BPJS</th><th>Kode Dokter BPJS</th><th>Jam Praktek</th><th class="text-center">Kuota/hari</th></tr></thead>
                <tbody>
                @foreach($dokters as $d)
                    <tr>
                        <td class="font-semibold">{{ $d->nama }}</td><td>{{ $d->poli->nama }}</td>
                        <td class="font-mono text-xs">{!! $d->poli->kd_poli_bpjs ?: '<span class="text-rose-600">kosong</span>' !!}</td>
                        <td class="font-mono text-xs">{!! $d->kd_dokter_bpjs ? e($d->kd_dokter_bpjs) : '<span class="text-rose-600">kosong</span>' !!}</td>
                        <td>{{ $d->jam_praktek ?: '—' }}</td><td class="text-center">{{ $d->kuota_harian }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            <input type="date" name="tanggal" value="{{ $tanggal->format('Y-m-d') }}" class="input w-auto" onchange="this.form.submit()">
            <span class="ml-auto text-sm text-slate-500"><b class="text-slate-800">{{ $kunjungans->where('sumber', 'mobile_jkn')->count() }}</b> booking Mobile JKN · <b class="text-slate-800">{{ $kunjungans->where('sumber', 'loket')->count() }}</b> antrean loket BPJS</span>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Antrean</th><th>Pasien</th><th>Sumber</th><th>Poli / Dokter</th><th>Status</th><th>Laporan ke BPJS</th><th></th></tr></thead>
                <tbody>
                @forelse($kunjungans as $k)
                    <tr>
                        <td class="font-mono font-bold">{{ $k->kode_antrian }}</td>
                        <td><div class="font-semibold">{{ $k->pasien->nama }}</div><div class="font-mono text-xs text-slate-400">{{ $k->pasien->no_kartu }}</div></td>
                        <td>@if($k->sumber === 'mobile_jkn')<x-badge color="emerald">📱 Mobile JKN</x-badge>@else<x-badge>Loket</x-badge>@endif</td>
                        <td>{{ $k->poli->nama }}<div class="text-xs text-slate-400">{{ $k->dokter->nama }} · {{ $k->jam_praktek }}</div></td>
                        <td><x-status :k="$k" /></td>
                        <td>
                            @php $c = ['terkirim' => 'emerald', 'gagal' => 'rose', 'belum' => 'slate'][$k->bpjs_antrean] ?? 'slate'; @endphp
                            <x-badge :color="$c">{{ $k->bpjs_antrean === 'terkirim' ? ($k->sumber === 'mobile_jkn' ? 'Tercatat di BPJS' : 'Terkirim') : ucfirst($k->bpjs_antrean ?? '—') }}</x-badge>
                            @if($k->bpjs_antrean_error)<div class="mt-1 max-w-xs text-xs {{ $k->status === 'batal' ? 'text-slate-500' : 'text-rose-600' }}">{{ $k->bpjs_antrean_error }}</div>@endif
                        </td>
                        <td class="text-right">
                            @if(in_array($k->bpjs_antrean, ['belum', 'gagal']) && $k->status !== 'batal')
                                <form method="POST" action="{{ route('bpjs.kirim-antrean', $k) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="refresh" class="size-4" /> Kirim</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="ticket" text="Belum ada antrean online pada tanggal ini." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
