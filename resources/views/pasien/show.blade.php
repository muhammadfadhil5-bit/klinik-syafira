<x-layouts.app :title="$pasien->nama">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <a href="{{ route('pasien.index') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Data Pasien</a>
        <div class="flex gap-2">
            <a href="{{ route('pasien.kartu', $pasien) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Kartu Pasien</a>
            @if(auth()->user()->hasRole('perawat', 'bidan', 'dokter', 'fisioterapis'))<a href="{{ route('rekam-medis.pasien', $pasien) }}" class="btn btn-secondary"><x-icon name="file" class="size-4" /> Rekam Medis</a>@endif
            <a href="{{ route('pasien.edit', $pasien) }}" class="btn btn-secondary"><x-icon name="edit" class="size-4" /> Ubah</a>
            @if(auth()->user()->hasRole('pendaftaran'))
                <a href="{{ route('pendaftaran.index', ['pasien_id' => $pasien->id]) }}" class="btn btn-primary"><x-icon name="user-plus" class="size-4" /> Daftarkan ke Poli</a>
            @endif
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card overflow-hidden">
            <div class="bg-gradient-to-br from-brand-600 to-brand-800 p-6 text-white">
                <div class="flex items-center gap-4">
                    <span class="grid size-14 place-items-center rounded-2xl bg-white/15 text-xl font-extrabold">{{ mb_substr($pasien->nama, 0, 1) }}</span>
                    <div>
                        <div class="text-lg font-extrabold leading-tight">{{ $pasien->nama }}</div>
                        <div class="mt-1 font-mono text-sm text-brand-100">RM {{ $pasien->no_rm }}</div>
                    </div>
                </div>
                @if($pasien->alergi)
                    <div class="mt-4 flex items-center gap-2 rounded-xl bg-rose-500/90 px-3 py-2 text-xs font-semibold"><x-icon name="alert" class="size-4" /> Alergi: {{ $pasien->alergi }}</div>
                @endif
            </div>
            <dl class="divide-y divide-slate-100 text-sm">
                @foreach([
                    'NIK' => $pasien->nik ?: '—',
                    'Kepala keluarga' => $pasien->nama_kepala_keluarga ?: '—',
                    'Jenis kelamin' => $pasien->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan',
                    'TTL' => trim(($pasien->tempat_lahir ? $pasien->tempat_lahir.', ' : '').$pasien->tanggal_lahir->translatedFormat('d F Y')),
                    'Umur' => $pasien->umur,
                    'Gol. darah' => $pasien->golongan_darah ?: '—',
                    'Agama' => $pasien->agama ?: '—',
                    'Pekerjaan' => $pasien->pekerjaan ?: '—',
                    'Telepon' => $pasien->telepon ?: '—',
                    'Alamat' => $pasien->alamat ?: '—',
                    'Riwayat penyakit' => $pasien->riwayat_penyakit ?: '—',
                    'Riwayat keluarga' => $pasien->riwayat_keluarga ?: '—',
                    'Penjamin' => ($pasien->penjamin?->nama ?? '—').($pasien->no_kartu ? ' · '.$pasien->no_kartu : ''),
                    'IHS SATUSEHAT' => $pasien->ihs_number ?: '—',
                    'Terdaftar' => $pasien->created_at->translatedFormat('d M Y'),
                ] as $k => $v)
                    <div class="grid grid-cols-3 gap-2 px-5 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="col-span-2 font-medium text-slate-800">{{ $v }}</dd></div>
                @endforeach
            </dl>
            @if(! $pasien->ihs_number && $pasien->nik)
                <form method="POST" action="{{ route('satusehat.pasien', $pasien) }}" class="border-t border-slate-100 p-4">@csrf
                    <button class="btn btn-secondary btn-sm w-full"><x-icon name="search" class="size-4" /> Cek IHS Number di SATUSEHAT</button>
                </form>
            @endif
        </div>

        <div class="space-y-6 xl:col-span-2">
        @if($pasien->odontogramTerakhir)
            <div class="card">
                <div class="card-head"><div class="card-title">Odontogram terakhir</div><span class="text-xs text-slate-400">{{ $pasien->odontogramTerakhir->kunjungan->tanggal->translatedFormat('d M Y') }}</span></div>
                <div class="card-body"><x-odontogram :data="$pasien->odontogramTerakhir->data" /></div>
            </div>
        @endif
        <div class="card">
            <div class="card-head"><div class="card-title">Riwayat kunjungan</div><x-badge color="brand">{{ $pasien->kunjungans_count }} kunjungan</x-badge></div>
            @if($pasien->kunjungans_count > $pasien->kunjungans->count())
                <div class="border-b border-slate-100 px-5 py-2 text-xs text-slate-500">Menampilkan {{ $pasien->kunjungans->count() }} kunjungan terakhir.@if(auth()->user()->hasRole('perawat', 'bidan', 'dokter', 'fisioterapis')) <a href="{{ route('rekam-medis.pasien', $pasien) }}" class="font-semibold text-brand-600 hover:underline">Lihat semua di rekam medis →</a>@endif</div>
            @endif
            <div class="p-5">
                @forelse($pasien->kunjungans as $k)
                    <div class="relative border-l-2 border-slate-200 pb-6 pl-6 last:pb-0">
                        <span class="absolute -left-[7px] top-1 size-3 rounded-full bg-{{ $k->poli->warna }}-500 ring-4 ring-white"></span>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-bold text-slate-800">{{ $k->tanggal->translatedFormat('d F Y') }}</span>
                            <x-badge :color="$k->poli->warna">{{ $k->poli->nama }}</x-badge>
                            <x-status :k="$k" />
                        </div>
                        <div class="mt-1 text-xs text-slate-500">{{ $k->dokter->nama }} · {{ $k->no_registrasi }}</div>
                        @if($k->rujukan)<div class="mt-1.5 inline-flex items-center gap-1.5 rounded-lg bg-amber-50 px-2 py-1 text-xs text-amber-800"><x-icon name="building" class="size-3.5" /> Dirujuk ke {{ $k->rujukan->tujuanLabel() }} — {{ $k->rujukan->nm_ppk }}</div>@endif
                        @if($k->keluhan)<div class="mt-2 text-sm"><span class="text-slate-500">Keluhan:</span> {{ $k->keluhan }}</div>@endif
                        @if($k->diagnosas->isNotEmpty())
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach($k->diagnosas as $d)<span class="rounded-lg bg-slate-100 px-2 py-1 text-xs"><b class="font-mono text-brand-700">{{ $d->icd10->kode }}</b> {{ $d->icd10->nama }}</span>@endforeach
                            </div>
                        @endif
                        @if($k->pemeriksaan && auth()->user()->hasRole('perawat', 'bidan', 'dokter', 'fisioterapis'))
                            <a href="{{ route('rekam-medis.show', $k) }}" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-brand-600 hover:underline">Lihat rekam medis <x-icon name="chevron-right" class="size-3" /></a>
                        @endif
                    </div>
                @empty
                    <x-empty icon="clipboard" text="Pasien belum pernah berkunjung." />
                @endforelse
            </div>
        </div>
        </div>
    </div>
</x-layouts.app>
