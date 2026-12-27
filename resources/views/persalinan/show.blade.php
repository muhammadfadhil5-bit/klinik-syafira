@php
    $ibu = $k->pasien;
    $aktif = $p->aktif();
    $bahaya = $aktif ? $p->tandaBahaya() : [];
    $lama = $p->lamaKala();
    $kala4 = $p->status === 'kala4';
    $sekarang = now()->format('Y-m-d\TH:i');
@endphp
<x-layouts.app :title="'Persalinan — '.$ibu->nama">
    <a href="{{ route('persalinan.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Ruang bersalin</a>

    <div class="card mb-6 flex flex-wrap items-center gap-4 p-5">
        <div class="min-w-48 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-extrabold text-slate-800">{{ $ibu->nama }}</h1>
                <x-badge :color="$p->statusWarna()">{{ $p->statusLabel() }}</x-badge>
                <span class="font-semibold text-slate-600">{{ $p->gpa() }}</span>
            </div>
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                <span>RM <b class="font-mono text-slate-700">{{ $ibu->no_rm }}</b></span><span>{{ $ibu->umur }}</span>
                @if($p->usiaKehamilan())<span>UK {{ $p->usiaKehamilan() }}</span>@endif
                @if($p->hpl)<span>HPL {{ $p->hpl->translatedFormat('d M Y') }}</span>@endif
                <span>Masuk {{ $p->masuk_at->format('d/m H:i') }}</span><span>{{ $k->dokter->nama }}</span><span>{{ $k->penjamin->nama }}</span>
            </div>
            <div class="mt-1 text-sm"><b>Keluhan:</b> {{ $k->keluhan }}</div>
            @if($ibu->alergi_lengkap)<div class="mt-1 text-xs font-semibold text-rose-700">⚠ Alergi: {{ $ibu->alergi_lengkap }}</div>@endif
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('pemeriksaan.edit', $k) }}" class="btn btn-secondary"><x-icon name="stethoscope" class="size-4" /> Pemeriksaan & tindakan</a>
            <a href="{{ route('persalinan.cetak', $p) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</a>
        </div>
    </div>

    @if($bahaya)
        <div class="mb-6 flex flex-wrap items-center gap-2 rounded-xl bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 ring-1 ring-rose-200">
            <x-icon name="alert" class="size-4" /> Tanda bahaya: {{ implode(' · ', $bahaya) }}
        </div>
    @endif

    {{-- Linimasa kala --}}
    <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        @foreach([
            ['Masuk / kala I', $p->masuk_at, null],
            ['Pembukaan lengkap (kala II)', $p->lengkap_at, null],
            ['Bayi lahir (kala III)', $p->lahir_at, $lama['kala2'] !== null ? 'Kala II '.$lama['kala2'].' menit' : null],
            ['Plasenta lahir (kala IV)', $p->plasenta_at, $lama['kala3'] !== null ? 'Kala III '.$lama['kala3'].' menit' : null],
            [$p->status === 'rujuk' ? 'Dirujuk' : 'Selesai', $p->selesai_at, $p->disposisi ? \App\Models\Persalinan::DISPOSISI[$p->disposisi] : null],
        ] as [$label, $waktu, $ket])
            <div @class(['rounded-xl p-3 ring-1', 'bg-white ring-slate-200' => $waktu, 'bg-slate-50 ring-slate-100 text-slate-400' => ! $waktu])>
                <div class="text-xs font-semibold">{{ $label }}</div>
                <div class="text-lg font-bold">{{ $waktu?->format('H:i') ?? '—' }}</div>
                @if($ket)<div class="text-xs text-slate-500">{{ $ket }}</div>@endif
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card">
                <div class="card-head"><div class="card-title">Partograf</div><span class="text-xs text-slate-500">{{ $p->observasis->count() }} observasi</span></div>
                <div class="card-body">@include('persalinan._partograf', ['p' => $p])</div>
            </div>

            @if($aktif)
                <form method="POST" action="{{ route('persalinan.observasi', $p) }}" class="card"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
                    @csrf
                    <div class="card-head"><div class="card-title">{{ $kala4 ? 'Pemantauan kala IV' : 'Observasi partograf' }}</div>
                        <span class="hint">{{ $kala4 ? 'Tiap 15 menit pada jam ke-1, tiap 30 menit pada jam ke-2' : 'DJJ, his & nadi tiap 30 menit; pembukaan, penurunan & TD tiap 4 jam' }}</span></div>
                    <div class="card-body grid gap-3 sm:grid-cols-4">
                        <x-field name="waktu" label="Waktu" type="datetime-local" :value="$sekarang" :max="$sekarang" required />
                        @unless($kala4)
                            <x-field name="djj" label="DJJ (x/menit)" type="number" min="50" max="220" />
                            <x-field name="pembukaan" label="Pembukaan (cm)" type="number" min="0" max="10" />
                            <x-field name="penurunan" label="Penurunan (/5)" type="number" min="0" max="5" />
                            <x-field name="his_per_10" label="His / 10 menit" type="number" min="0" max="10" />
                            <x-field name="his_detik" label="Lama his (detik)" type="number" min="0" max="120" />
                            <x-field name="air_ketuban" label="Air ketuban" type="select" :options="['' => '—'] + \App\Models\Persalinan::AIR_KETUBAN" />
                            <x-field name="molase" label="Molase" type="select" :options="['' => '—', 0 => '0', 1 => '1', 2 => '2', 3 => '3']" />
                        @endunless
                        <x-field name="td_sistolik" label="TD sistolik" type="number" min="40" max="300" />
                        <x-field name="td_diastolik" label="TD diastolik" type="number" min="20" max="200" />
                        <x-field name="nadi" label="Nadi" type="number" min="20" max="250" />
                        <x-field name="suhu" label="Suhu (°C)" type="number" step="0.1" min="30" max="43" />
                        @if($kala4)
                            <x-field name="kontraksi_uterus" label="Kontraksi uterus" type="select" :options="['' => '—', 'baik' => 'Baik (keras)', 'lembek' => 'Lembek']" />
                            <x-field name="perdarahan_ml" label="Perdarahan (ml)" type="number" min="0" max="5000" />
                        @endif
                        <x-field name="catatan" label="Catatan" class="sm:col-span-4" />
                    </div>
                    <div class="flex justify-end border-t border-slate-100 p-4"><button class="btn btn-primary"><x-icon name="plus" class="size-4" /> Simpan observasi</button></div>
                </fieldset></form>
            @endif

            <div class="card">
                <div class="card-head"><div class="card-title">Riwayat observasi</div></div>
                <div class="overflow-x-auto">
                    <table class="table text-sm">
                        <thead><tr><th>Waktu</th><th>DJJ</th><th>Ø</th><th>Turun</th><th>His</th><th>Ketuban</th><th>TD</th><th>N</th><th>S</th><th>Uterus / darah</th><th>Petugas</th><th></th></tr></thead>
                        <tbody>
                        @forelse($p->observasis->reverse() as $o)
                            <tr>
                                <td class="whitespace-nowrap">{{ $o->waktu->format('d/m H:i') }}</td>
                                <td @class(['font-bold text-rose-600' => $o->djj && ($o->djj < 110 || $o->djj > 160)])>{{ $o->djj ?? '—' }}</td>
                                <td>{{ $o->pembukaan !== null ? $o->pembukaan.' cm' : '—' }}</td>
                                <td>{{ $o->penurunan !== null ? $o->penurunan.'/5' : '—' }}</td>
                                <td>{{ $o->his_per_10 !== null ? $o->his_per_10.'×'.($o->his_detik ? ' '.$o->his_detik.'″' : '') : '—' }}</td>
                                <td @class(['font-bold text-rose-600' => in_array($o->air_ketuban, ['M', 'D'], true)])>{{ $o->air_ketuban ?? '—' }}{{ $o->molase !== null ? ' · M'.$o->molase : '' }}</td>
                                <td>{{ $o->td_sistolik ? $o->td_sistolik.'/'.$o->td_diastolik : '—' }}</td>
                                <td>{{ $o->nadi ?? '—' }}</td>
                                <td>{{ $o->suhu ?? '—' }}</td>
                                <td>{{ $o->kontraksi_uterus ?? '' }}{{ $o->perdarahan_ml !== null ? ' '.$o->perdarahan_ml.' ml' : '' }}{{ ! $o->kontraksi_uterus && $o->perdarahan_ml === null ? '—' : '' }}</td>
                                <td class="text-xs">{{ $o->petugas?->name }}@if($o->catatan)<div class="text-slate-500">{{ $o->catatan }}</div>@endif</td>
                                <td>
                                    @if($aktif && $o->petugas_id === auth()->id() && $o->created_at->gt(now()->subHour()))
                                        <form method="POST" action="{{ route('persalinan.observasi.hapus', [$p, $o]) }}" onsubmit="return confirm('Hapus observasi ini?')"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-rose-600"><x-icon name="trash" class="size-4" /></button></fieldset></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="12"><x-empty icon="activity" text="Belum ada observasi." /></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <form method="POST" action="{{ route('persalinan.obstetri', $p) }}" class="card" x-data="{ ketuban: @js(old('ketuban', $p->ketuban)) }"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
                @csrf @method('PUT')
                <div class="card-head"><div class="card-title">Data obstetri</div></div>
                <div class="card-body grid grid-cols-3 gap-3">
                    <x-field name="gravida" label="G" type="number" min="1" :value="$p->gravida" required />
                    <x-field name="para" label="P" type="number" min="0" :value="$p->para" required />
                    <x-field name="abortus" label="A" type="number" min="0" :value="$p->abortus" required />
                    <x-field name="hpht" label="HPHT" type="date" :value="$p->hpht?->format('Y-m-d')" class="col-span-3" />
                    <x-field name="ketuban" label="Ketuban" type="select" :options="['utuh' => 'Utuh', 'pecah' => 'Pecah']" x-model="ketuban" class="col-span-3" />
                    <div x-show="ketuban==='pecah'" x-cloak class="col-span-3"><x-field name="ketuban_pecah_at" label="Pecah pukul" type="datetime-local" :value="$p->ketuban_pecah_at?->format('Y-m-d\TH:i')" /></div>
                    <x-field name="kala1_at" label="Mulai kala I (his teratur)" type="datetime-local" :value="$p->kala1_at?->format('Y-m-d\TH:i')" class="col-span-3" />
                </div>
                <div class="flex justify-end border-t border-slate-100 p-3"><button class="btn btn-secondary btn-sm">Simpan</button></div>
            </fieldset></form>

            @if($p->status === 'kala1')
                <form method="POST" action="{{ route('persalinan.kala', $p) }}" class="card"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
                    @csrf <input type="hidden" name="kejadian" value="lengkap">
                    <div class="card-head"><div class="card-title">Pembukaan lengkap</div></div>
                    <div class="card-body space-y-3">
                        <x-field name="waktu" label="Pukul" type="datetime-local" :value="$sekarang" :max="$sekarang" required />
                        <button class="btn btn-secondary w-full">Mulai kala II</button>
                        <p class="hint">Otomatis tercatat bila observasi pembukaan 10 cm.</p>
                    </div>
                </fieldset></form>
            @endif

            @if($aktif && in_array($p->status, ['kala1', 'kala2', 'kala3'], true))
                <form method="POST" action="{{ route('persalinan.bayi', $p) }}" class="card" x-data="{ keadaan: @js(old('keadaan', 'hidup')) }"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
                    @csrf
                    <div class="card-head"><div class="card-title">{{ $p->bayis->isEmpty() ? 'Bayi lahir' : 'Bayi berikutnya (gemelli)' }}</div></div>
                    <div class="card-body grid grid-cols-2 gap-3">
                        <x-field name="lahir_at" label="Lahir pukul" type="datetime-local" :value="$sekarang" :max="$sekarang" required class="col-span-2" />
                        <x-field name="jenis_kelamin" label="Jenis kelamin" type="select" :options="['' => '—', 'L' => 'Laki-laki', 'P' => 'Perempuan']" required />
                        <x-field name="keadaan" label="Keadaan" type="select" :options="\App\Models\PersalinanBayi::KEADAAN" x-model="keadaan" />
                        <x-field name="jenis_persalinan" label="Cara persalinan" type="select" :options="\App\Models\Persalinan::JENIS" :value="$p->jenis_persalinan ?? 'spontan'" class="col-span-2" />
                        <x-field name="berat_gram" label="Berat (g)" type="number" min="300" max="7000" />
                        <x-field name="panjang_cm" label="Panjang (cm)" type="number" step="0.1" />
                        <x-field name="lingkar_kepala_cm" label="Lingkar kepala (cm)" type="number" step="0.1" />
                        <div></div>
                        <x-field name="apgar_1" label="APGAR menit 1" type="number" min="0" max="10" />
                        <x-field name="apgar_5" label="APGAR menit 5" type="number" min="0" max="10" />
                        <div x-show="keadaan==='hidup'" class="col-span-2 grid grid-cols-2 gap-2 text-sm">
                            @foreach(['imd' => 'IMD', 'vit_k' => 'Vitamin K1', 'hb0' => 'Hepatitis B0', 'salep_mata' => 'Salep mata'] as $f => $l)
                                <label class="flex items-center gap-2"><input type="checkbox" name="{{ $f }}" value="1" class="rounded text-brand-600" @checked(old($f))> {{ $l }}</label>
                            @endforeach
                        </div>
                        <x-field name="kelainan" label="Kelainan / catatan" class="col-span-2" />
                    </div>
                    <div class="border-t border-slate-100 p-3"><button class="btn btn-primary w-full">Catat bayi lahir</button>
                        <p class="hint mt-2">Bayi lahir hidup otomatis didaftarkan sebagai pasien "By. Ny. {{ $ibu->nama }}" dengan No. KK & alamat ibu.</p></div>
                </fieldset></form>
            @endif

            @if($p->status === 'kala3')
                <form method="POST" action="{{ route('persalinan.kala', $p) }}" class="card"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
                    @csrf <input type="hidden" name="kejadian" value="plasenta">
                    <div class="card-head"><div class="card-title">Plasenta lahir</div></div>
                    <div class="card-body grid grid-cols-2 gap-3">
                        <x-field name="waktu" label="Pukul" type="datetime-local" :value="$sekarang" :max="$sekarang" required class="col-span-2" />
                        <x-field name="plasenta_lengkap" label="Plasenta" type="select" :options="[1 => 'Lengkap', 0 => 'Tidak lengkap']" />
                        <x-field name="laserasi" label="Laserasi perineum" type="select" :options="['' => '—', 0 => 'Tidak ada', 1 => 'Derajat 1', 2 => 'Derajat 2', 3 => 'Derajat 3', 4 => 'Derajat 4']" />
                        <x-field name="perdarahan_ml" label="Perdarahan (ml)" type="number" min="0" max="5000" class="col-span-2" />
                    </div>
                    <div class="border-t border-slate-100 p-3"><button class="btn btn-primary w-full">Plasenta lahir — mulai kala IV</button></div>
                </fieldset></form>
            @endif

            @if($p->bayis->isNotEmpty())
                <div class="card">
                    <div class="card-head"><div class="card-title">Bayi</div></div>
                    <div class="card-body space-y-3 text-sm">
                        @foreach($p->bayis as $b)
                            <div class="rounded-xl p-3 ring-1 ring-slate-200">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold">{{ $b->pasien?->nama ?? 'Bayi '.$b->urutan }}</span>
                                    <x-badge :color="$b->keadaan === 'hidup' ? 'emerald' : 'slate'">{{ \App\Models\PersalinanBayi::KEADAAN[$b->keadaan] }}</x-badge>
                                    @if($b->kategoriBerat() && $b->kategoriBerat() !== 'Normal')<x-badge color="amber">{{ $b->kategoriBerat() }}</x-badge>@endif
                                    @if($b->asfiksia())<x-badge color="rose">{{ $b->asfiksia() }}</x-badge>@endif
                                </div>
                                <div class="mt-1 text-slate-600">{{ $b->lahir_at->format('d/m H:i') }} · {{ $b->jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan' }}
                                    · {{ $b->berat_gram ? number_format($b->berat_gram, 0, ',', '.').' g' : '—' }} · {{ $b->panjang_cm ? $b->panjang_cm.' cm' : '—' }}
                                    @if($b->apgar_1 !== null)· APGAR {{ $b->apgar_1 }}/{{ $b->apgar_5 }}@endif</div>
                                <div class="mt-1 text-xs text-slate-500">
                                    {{ collect(['IMD' => $b->imd, 'Vit K1' => $b->vit_k, 'HB0' => $b->hb0, 'Salep mata' => $b->salep_mata])->map(fn ($v, $l) => ($v ? '✓ ' : '✗ ').$l)->join(' · ') }}
                                </div>
                                @if($b->pasien)<a href="{{ route('pasien.show', $b->pasien) }}" class="mt-1 inline-block text-xs font-semibold text-brand-700">RM {{ $b->pasien->no_rm }} →</a>@endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($aktif)
                <form method="POST" action="{{ route('persalinan.selesai', $p) }}" class="card" x-data="{ d: @js(old('disposisi', $kala4 ? 'nifas' : 'rujuk')) }"><fieldset class="contents" @disabled(auth()->user()->hanyaLihatMedis())>
                    @csrf
                    <div class="card-head"><div class="card-title">{{ $kala4 ? 'Selesai kala IV' : 'Rujuk / akhiri' }}</div></div>
                    <div class="card-body space-y-3">
                        <x-field name="disposisi" label="Ibu selanjutnya" type="select" :options="$kala4 ? \App\Models\Persalinan::DISPOSISI : ['rujuk' => 'Dirujuk', 'meninggal' => 'Meninggal']" x-model="d" />
                        <x-field name="keadaan_ibu" label="Keadaan ibu" type="select" :options="\App\Models\Persalinan::KEADAAN_IBU" />
                        <x-field name="jenis_penolong" label="Jenis penolong" type="select" :options="['' => '—'] + \App\Models\Persalinan::JENIS_PENOLONG" :value="$p->jenis_penolong ?: ($p->penolong?->hasRole('bidan') ? 'bidan' : ($p->penolong?->hasRole('dokter') ? 'dokter' : ''))" />
                        <x-field name="catatan" label="Keterangan" type="textarea" rows="2" x-bind:placeholder="{ rujuk: 'Tujuan & alasan rujukan (mis. partus lama, KPD > 24 jam, preeklamsia)', meninggal: 'Waktu & sebab kematian' }[d] || 'Opsional'" />
                        <button class="btn w-full" :class="d === 'rujuk' || d === 'meninggal' ? 'btn-danger' : 'btn-primary'" x-text="d === 'rawat_inap' ? 'Selesai & admisi rawat inap' : 'Simpan & tutup persalinan'"></button>
                    </div>
                </fieldset></form>
            @else
                <div class="card"><div class="card-body text-sm">
                    <div><span class="text-slate-500">Keadaan ibu:</span> {{ \App\Models\Persalinan::KEADAAN_IBU[$p->keadaan_ibu] ?? '—' }}</div>
                    <div><span class="text-slate-500">Cara persalinan:</span> {{ \App\Models\Persalinan::JENIS[$p->jenis_persalinan] ?? '—' }}</div>
                    <div><span class="text-slate-500">Laserasi / perdarahan:</span> {{ $p->laserasi !== null ? 'derajat '.$p->laserasi : '—' }} / {{ $p->perdarahan_ml !== null ? $p->perdarahan_ml.' ml' : '—' }}</div>
                    <div><span class="text-slate-500">Penolong:</span> {{ $p->penolong?->name ?? '—' }}@if($p->jenis_penolong) ({{ \App\Models\Persalinan::JENIS_PENOLONG[$p->jenis_penolong] ?? $p->jenis_penolong }})@endif</div>
                    @if($p->catatan)<div class="mt-1">{{ $p->catatan }}</div>@endif
                </div></div>
            @endif
        </div>
    </div>
</x-layouts.app>
