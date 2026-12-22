<x-layouts.app title="Jadwal Dokter">
    <x-page-header title="Jadwal Dokter" subtitle="Jadwal praktik 7 hari dan jadwal khusus: dokter tidak hadir (dengan pengganti) atau jam praktik berbeda.">
        <x-slot:actions>
            <form class="flex items-center gap-2">
                <a href="{{ route('jadwal-dokter.index', ['mulai' => $mulai->copy()->subDays(7)->toDateString()]) }}" class="btn btn-secondary btn-sm" title="Minggu sebelumnya">‹</a>
                <input type="date" name="mulai" value="{{ $mulai->toDateString() }}" class="input w-auto" onchange="this.form.submit()">
                <a href="{{ route('jadwal-dokter.index', ['mulai' => $mulai->copy()->addDays(7)->toDateString()]) }}" class="btn btn-secondary btn-sm" title="Minggu berikutnya">›</a>
            </form>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-head"><div class="card-title">Jadwal {{ $hari->first()->translatedFormat('d M') }} – {{ $hari->last()->translatedFormat('d M Y') }}</div></div>
            <div class="overflow-x-auto">
                <table class="table text-sm">
                    <thead><tr><th>Dokter</th>@foreach($hari as $tgl)<th class="text-center {{ $tgl->isToday() ? 'text-brand-700' : '' }}">{{ $tgl->translatedFormat('D') }}<div class="font-normal text-slate-400">{{ $tgl->format('d/m') }}</div></th>@endforeach</tr></thead>
                    <tbody>
                    @forelse($dokters as $d)
                        <tr>
                            <td class="whitespace-nowrap"><div class="font-semibold">{{ $d->nama }}</div><div class="text-xs text-slate-400">{{ $d->poli?->nama }}</div></td>
                            @foreach($hari as $tgl)
                                @php $j = $jadwal[$d->id][$tgl->toDateString()]; @endphp
                                <td class="text-center align-top">
                                    @if(! $j['hadir'])
                                        <div class="rounded-lg bg-rose-50 px-1.5 py-1 text-xs font-semibold text-rose-700" title="{{ $j['ket'] }}">Tidak hadir</div>
                                        @if(str_contains((string) $j['ket'], 'digantikan'))<div class="mt-0.5 text-[11px] leading-tight text-slate-500">→ {{ \Illuminate\Support\Str::after($j['ket'], 'digantikan ') }}</div>@endif
                                    @elseif($j['jam'])
                                        <div @class(['rounded-lg px-1.5 py-1 text-xs font-medium', 'bg-sky-50 text-sky-800' => $j['ket'], 'text-slate-700' => ! $j['ket']]) title="{{ $j['ket'] }}">{{ $j['jam'] }}</div>
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                    @if($j['pasien'])<div class="mt-0.5 text-[11px] text-slate-400">{{ $j['pasien'] }} pasien</div>@endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-empty /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <p class="hint border-t border-slate-100 px-5 py-3">Jadwal mingguan diatur di Data Master → Dokter. <span class="rounded bg-sky-50 px-1 text-sky-800">Biru</span> = jam khusus, <span class="rounded bg-rose-50 px-1 text-rose-700">merah</span> = tidak hadir.</p>
        </div>

        <form method="POST" action="{{ route('jadwal-dokter.store') }}" class="card h-fit"
              x-data="{ jenis: @js(old('jenis', 'tidak_hadir')), dokter: @js((string) old('dokter_id', '')), pengganti: @js((string) old('dokter_pengganti_id', '')), mulai: @js(old('tanggal_mulai', today()->toDateString())), selesai: @js(old('tanggal_selesai', today()->toDateString())),
                        dokters: @js($dokters->map(fn ($d) => ['id' => (string) $d->id, 'nama' => $d->nama, 'poli_id' => $d->poli_id])),
                        get poliDokter() { return this.dokters.find(d => d.id === this.dokter)?.poli_id },
                        get calonPengganti() { return this.dokters.filter(d => d.id !== this.dokter && d.poli_id === this.poliDokter) } }"
              x-init="$watch('dokter', () => { if (!calonPengganti.some(d => d.id === pengganti)) pengganti = '' }); $watch('mulai', v => { if (selesai < v) selesai = v })">
            @csrf
            <div class="card-head"><div class="card-title">Tambah jadwal khusus</div></div>
            <div class="card-body space-y-4">
                <div>
                    <label class="label">Dokter <span class="text-rose-500">*</span></label>
                    <select name="dokter_id" x-model="dokter" class="input" required>
                        <option value="">— pilih dokter —</option>
                        @foreach($dokters as $d)<option value="{{ $d->id }}">{{ $d->nama }} · {{ $d->poli?->nama }}</option>@endforeach
                    </select>
                    @error('dokter_id')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <span class="label">Jenis</span>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(\App\Models\JadwalKhususDokter::JENIS as $k => $label)
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:ring-2 has-checked:ring-brand-400">
                                <input type="radio" name="jenis" value="{{ $k }}" x-model="jenis" class="text-brand-600"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label">Dari tanggal</label><input type="date" name="tanggal_mulai" x-model="mulai" min="{{ today()->toDateString() }}" class="input" required>@error('tanggal_mulai')<p class="error">{{ $message }}</p>@enderror</div>
                    <div><label class="label">Sampai tanggal</label><input type="date" name="tanggal_selesai" x-model="selesai" :min="mulai" class="input" required>@error('tanggal_selesai')<p class="error">{{ $message }}</p>@enderror</div>
                </div>
                <div x-show="jenis === 'ubah_jam'" x-cloak>
                    <label class="label">Jam praktik <span class="text-rose-500">*</span></label>
                    <input name="jam_praktek" value="{{ old('jam_praktek') }}" placeholder="13:00-17:00" class="input" :disabled="jenis !== 'ubah_jam'">
                    @error('jam_praktek')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div x-show="jenis === 'tidak_hadir'" class="space-y-3">
                    <div>
                        <label class="label">Dokter pengganti</label>
                        <select name="dokter_pengganti_id" x-model="pengganti" class="input" :disabled="jenis !== 'tidak_hadir' || !dokter">
                            <option value="">— tanpa pengganti (poli tutup untuk dokter ini) —</option>
                            <template x-for="d in calonPengganti" :key="d.id"><option :value="d.id" x-text="d.nama" :selected="d.id === pengganti"></option></template>
                        </select>
                        <p class="hint">Hanya dokter di poli yang sama. Pendaftaran ke dokter yang tidak hadir otomatis dialihkan ke pengganti.</p>
                        @error('dokter_pengganti_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <label x-show="pengganti" class="flex items-start gap-2 text-sm"><input type="checkbox" name="pindahkan" value="1" checked class="mt-0.5 size-4 rounded border-slate-300 text-brand-600"> <span>Pindahkan pasien yang sudah booking / menunggu ke dokter pengganti</span></label>
                </div>
                <div><label class="label">Keterangan</label><input name="keterangan" value="{{ old('keterangan') }}" maxlength="255" placeholder="mis. Cuti, seminar, sakit" class="input"></div>
            </div>
            <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="btn btn-primary"><x-icon name="calendar" class="size-4" /> Simpan jadwal khusus</button></div>
        </form>
    </div>

    <div class="card mt-6">
        <div class="card-head"><div class="card-title">Jadwal khusus aktif & mendatang</div></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Dokter</th><th>Jenis</th><th>Pengganti / Jam</th><th>Keterangan</th><th>Dicatat</th><th></th></tr></thead>
                <tbody>
                @forelse($khusus as $j)
                    <tr>
                        <td class="whitespace-nowrap">{{ $j->rentang() }}</td>
                        <td><div class="font-semibold">{{ $j->dokter?->nama }}</div><div class="text-xs text-slate-400">{{ $j->dokter?->poli?->nama }}</div></td>
                        <td><span @class(['badge', 'bg-rose-50 text-rose-700' => $j->tidakHadir(), 'bg-sky-50 text-sky-700' => ! $j->tidakHadir()])>{{ \App\Models\JadwalKhususDokter::JENIS[$j->jenis] ?? $j->jenis }}</span></td>
                        <td>{{ $j->tidakHadir() ? ($j->pengganti?->nama ?? '—') : $j->jam_praktek }}</td>
                        <td class="text-sm text-slate-600">{{ $j->keterangan ?? '—' }}</td>
                        <td class="text-xs text-slate-500">{{ $j->user?->name ?? '—' }}<div>{{ $j->created_at?->translatedFormat('d M H:i') }}</div></td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('jadwal-dokter.destroy', $j) }}" onsubmit="return confirm('Hapus jadwal khusus ini? Dokter kembali ke jadwal biasa (pasien yang sudah dipindah tidak dikembalikan).')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-rose-600"><x-icon name="trash" class="size-4" /></button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
