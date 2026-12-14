<x-layouts.app title="Persalinan">
    <x-page-header title="Ruang Bersalin (VK)" subtitle="Ibu inpartu diurutkan menurut tahap persalinan: kala II, III, IV, lalu kala I.">
        <x-slot:actions><a href="{{ route('persalinan.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Ibu datang</a></x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Ibu dalam persalinan" :value="$rekap['aktif']" icon="heart" color="violet" />
        <x-stat label="Bayi lahir hidup bulan ini" :value="$rekap['lahir_bulan_ini']" icon="users" color="emerald" />
        <x-stat label="BBLR bulan ini" :value="$rekap['bblr']" icon="alert" color="amber" sub="Berat lahir < 2.500 g" />
        <x-stat label="Dirujuk bulan ini" :value="$rekap['rujuk']" icon="building" color="slate" />
    </div>

    <div class="card">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                @foreach(['aktif' => 'Dalam persalinan', 'selesai' => 'Selesai 7 hari terakhir'] as $kode => $l)
                    <a href="{{ route('persalinan.index', ['tab' => $kode]) }}" @class(['rounded-lg px-3 py-1.5', 'bg-white text-brand-700 shadow-sm' => $tab === $kode, 'text-slate-500' => $tab !== $kode])>{{ $l }}</a>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Tahap</th><th>Ibu</th><th>Obstetri</th><th>Observasi terakhir</th><th>Masuk</th><th>Bayi</th><th></th></tr></thead>
                <tbody>
                @forelse($persalinan as $p)
                    @php $k = $p->kunjungan; $o = $p->observasis->last(); $bahaya = $p->aktif() ? $p->tandaBahaya() : []; @endphp
                    <tr @class(['bg-rose-50/50' => $bahaya])>
                        <td>
                            <x-badge :color="$p->statusWarna()">{{ $p->statusLabel() }}</x-badge>
                            @foreach($bahaya as $b)<div class="mt-1 text-[11px] font-semibold text-rose-600">⚠ {{ $b }}</div>@endforeach
                        </td>
                        <td><div class="font-semibold">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }} · {{ $k->pasien->umur }} · {{ $k->penjamin->nama }}</div></td>
                        <td class="text-sm"><span class="font-semibold">{{ $p->gpa() }}</span>
                            @if($p->usiaKehamilan())<div class="text-xs text-slate-500">UK {{ $p->usiaKehamilan() }}</div>@endif
                            <div class="text-xs text-slate-500">Ketuban {{ $p->ketuban }}</div></td>
                        <td class="text-sm">
                            @if($o)
                                <div>{{ $o->waktu->format('H:i') }} · @if($o->pembukaan !== null)Ø {{ $o->pembukaan }} cm @endif @if($o->djj)· DJJ {{ $o->djj }}@endif</div>
                                <div class="text-xs text-slate-400">{{ $o->waktu->diffForHumans(short: true) }}</div>
                            @else<span class="text-xs text-amber-600">Belum ada observasi</span>@endif
                        </td>
                        <td class="whitespace-nowrap text-sm">{{ $p->masuk_at->format('d/m H:i') }}<div class="text-xs text-slate-400">{{ $k->dokter->nama }}</div></td>
                        <td class="text-sm">
                            @forelse($p->bayis as $b)
                                <div>{{ $b->jenis_kelamin }} · {{ $b->berat_gram ? number_format($b->berat_gram, 0, ',', '.').' g' : '—' }} @if($b->apgar_5 !== null)· A {{ $b->apgar_1 }}/{{ $b->apgar_5 }}@endif</div>
                            @empty<span class="text-slate-400">—</span>@endforelse
                            @if($p->disposisi)<div class="mt-1 text-xs font-semibold text-slate-600">{{ \App\Models\Persalinan::DISPOSISI[$p->disposisi] }}</div>@endif
                        </td>
                        <td class="text-right">
                            @if(auth()->user()->hasRole('bidan', 'perawat', 'dokter'))
                                <a href="{{ route('persalinan.show', $p) }}" class="btn btn-primary btn-sm">{{ $p->aktif() ? 'Pantau' : 'Lihat' }}</a>
                            @else
                                <a href="{{ route('persalinan.cetak', $p) }}" target="_blank" class="btn btn-secondary btn-sm">Cetak</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="heart" text="{{ $tab === 'aktif' ? 'Tidak ada ibu dalam persalinan.' : 'Belum ada persalinan selesai dalam 7 hari terakhir.' }}" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
