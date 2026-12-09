<x-layouts.app title="Pemeriksaan">
    <x-page-header title="Pemeriksaan Pasien" :subtitle="auth()->user()->role === 'dokter' ? 'Daftar pasien Anda hari ini.' : 'Daftar pasien yang terdaftar di poli.'" />

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach(['' => 'Semua', 'menunggu' => 'Menunggu', 'dipanggil' => 'Dipanggil', 'diperiksa' => 'Diperiksa', 'kasir' => 'Ke Kasir', 'selesai' => 'Selesai'] as $s => $l)
            <a href="{{ request()->fullUrlWithQuery(['status' => $s ?: null]) }}" @class(['rounded-full px-3.5 py-1.5 text-sm font-semibold ring-1 transition', 'bg-brand-600 text-white ring-brand-600' => request('status', '') === $s, 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50' => request('status', '') !== $s])>{{ $l }}</a>
        @endforeach
        <form class="ml-auto flex gap-2">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <select name="poli_id" class="input w-auto py-1.5" onchange="this.form.submit()"><option value="">Semua poli</option>@foreach($polis as $p)<option value="{{ $p->id }}" @selected(request('poli_id')==$p->id)>{{ $p->nama }}</option>@endforeach</select>
            <input type="date" name="tanggal" value="{{ request('tanggal', date('Y-m-d')) }}" class="input w-auto py-1.5" onchange="this.form.submit()">
        </form>
    </div>

    <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
        @forelse($kunjungans as $k)
            <div @class(['card flex flex-col p-5 transition hover:shadow-md', 'ring-2 ring-sky-300' => $k->status === 'dipanggil'])>
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="rounded-xl bg-{{ $k->poli->warna }}-50 px-2.5 py-1.5 font-mono text-lg font-black text-{{ $k->poli->warna }}-700">{{ $k->kode_antrian }}</span>
                        <div>
                            <div class="font-bold text-slate-800">{{ $k->pasien->nama }}</div>
                            <div class="text-xs text-slate-500">RM {{ $k->pasien->no_rm }} · {{ $k->pasien->jenis_kelamin }} · {{ $k->pasien->umur }}</div>
                        </div>
                    </div>
                    <x-status :k="$k" />
                </div>
                <div class="mt-3 flex-1 rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-600"><span class="text-xs font-semibold text-slate-400">Keluhan</span><br>{{ $k->keluhan ?: '—' }}</div>
                <div class="mt-3 flex items-center justify-between text-xs text-slate-500">
                    <span>{{ $k->dokter->nama }} · {{ $k->penjamin->nama }}</span>
                    @if(in_array($k->status, ['menunggu', 'dipanggil', 'diperiksa']))
                        <a href="{{ route('pemeriksaan.edit', $k) }}" class="btn btn-primary btn-sm"><x-icon name="stethoscope" class="size-4" /> Periksa</a>
                    @elseif($k->status === 'kasir' && ! $k->pembayaran)
                        <a href="{{ route('pemeriksaan.edit', $k) }}" class="btn btn-secondary btn-sm"><x-icon name="edit" class="size-4" /> Koreksi</a>
                    @else
                        <a href="{{ route('rekam-medis.show', $k) }}" class="btn btn-secondary btn-sm"><x-icon name="eye" class="size-4" /> Rekam medis</a>
                    @endif
                </div>
            </div>
        @empty
            <div class="card md:col-span-2 2xl:col-span-3"><x-empty icon="stethoscope" text="Tidak ada pasien." /></div>
        @endforelse
    </div>
</x-layouts.app>
