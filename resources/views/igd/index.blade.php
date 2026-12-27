<x-layouts.app title="IGD">
    <x-page-header title="Instalasi Gawat Darurat" subtitle="Papan pasien diurutkan menurut level triase lalu waktu tiba.">
        <x-slot:actions><a href="{{ route('igd.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Pasien datang</a></x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Pasien IGD hari ini" :value="$mutu['jumlah']" icon="activity" color="rose" />
        <x-stat label="Belum ditriase" :value="(int) ($mutu['per_level']['belum'] ?? 0)" icon="alert" color="amber" />
        <x-stat label="Rata-rata waktu tanggap" :value="$mutu['rata_tanggap'] === null ? '—' : $mutu['rata_tanggap'].' menit'" icon="clock" color="sky" sub="Tiba → ditangani dokter" />
        <x-stat label="Sesuai target triase" :value="$mutu['sesuai_target'] === null ? '—' : $mutu['sesuai_target'].'%'" icon="check" color="emerald" sub="Indikator mutu waktu tanggap" />
    </div>

    <div class="card">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                @foreach(['aktif' => 'Pasien aktif', 'selesai' => 'Selesai 24 jam terakhir'] as $k => $l)
                    <a href="{{ route('igd.index', ['tab' => $k]) }}" @class(['rounded-lg px-3 py-1.5', 'bg-white text-brand-700 shadow-sm' => $tab === $k, 'text-slate-500' => $tab !== $k])>{{ $l }}</a>
                @endforeach
            </div>
            <div class="ml-auto flex flex-wrap gap-1.5 text-[11px]">
                @foreach(\App\Models\IgdTriase::LEVEL as $lv => [$l, $w, $target])
                    @if($lv > 0)<x-badge :color="$w">{{ $lv }} · {{ $l }} · ≤{{ $target }}′</x-badge>@endif
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Triase</th><th>Pasien</th><th>Keluhan</th><th>Tiba</th><th>Dokter</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($pasien as $k)
                    @php $t = $k->triase; @endphp
                    <tr @class(['bg-rose-50/50' => $t?->level === 1])>
                        <td>
                            @if($t?->level !== null)
                                <x-badge :color="$t->levelWarna()">{{ $t->level ?: 'DOA' }} · {{ $t->levelLabel() }}</x-badge>
                            @else
                                <x-badge color="slate">Belum triase</x-badge>
                            @endif
                            @if($t?->lewatTarget() && ! in_array($k->status, ['selesai', 'batal']))<div class="mt-1 text-[11px] font-semibold text-rose-600">Melewati target tanggap</div>@endif
                        </td>
                        <td><div class="font-semibold">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }} · {{ $k->pasien->jenis_kelamin }} · {{ $k->pasien->umur }} · {{ $k->penjamin->nama }}</div></td>
                        <td class="max-w-xs text-sm">{{ \Illuminate\Support\Str::limit($k->keluhan, 80) }}
                            @if($t)<div class="text-xs text-slate-500">{{ $t->jenis_kasus === 'trauma' ? 'Trauma' : 'Non-trauma' }} · {{ \App\Models\IgdTriase::CARA_DATANG[$t->cara_datang] ?? $t->cara_datang }}</div>@endif</td>
                        <td class="whitespace-nowrap text-sm">{{ $t?->tiba_at?->format('H:i') }}<div class="text-xs text-slate-400">{{ $t?->tiba_at?->diffForHumans(short: true) }}</div>
                            @if($t?->waktuTanggap() !== null)<div class="text-xs text-slate-500">tanggap {{ $t->waktuTanggap() }}′</div>@endif</td>
                        <td class="text-sm">{{ $k->dokter->nama }}</td>
                        <td><x-status :k="$k" />
                            @if($t?->disposisi)<div class="mt-1 text-xs font-semibold text-slate-600">{{ \App\Models\IgdTriase::DISPOSISI[$t->disposisi] }}</div>@endif</td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                @if(auth()->user()->hasRole('perawat', 'dokter'))
                                    <a href="{{ route('igd.triase', $k) }}" class="btn btn-secondary btn-sm">{{ $t?->level === null ? 'Triase' : 'Ubah triase' }}</a>
                                    @if($t?->level && in_array($k->status, ['menunggu', 'dipanggil', 'diperiksa'], true))
                                        <form method="POST" action="{{ route('igd.tangani', $k) }}"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>@csrf<button class="btn btn-primary btn-sm">{{ $k->status === 'menunggu' ? 'Tangani' : 'Pemeriksaan' }}</button></fieldset></form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="activity" text="{{ $tab === 'aktif' ? 'Tidak ada pasien di IGD.' : 'Belum ada pasien selesai dalam 24 jam terakhir.' }}" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
