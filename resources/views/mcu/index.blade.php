<x-layouts.app title="Medical Check-up">
    <x-page-header title="Medical Check-up" subtitle="Peserta MCU per tanggal: pemeriksaan fisik, hasil penunjang paket, kesimpulan dokter & surat hasil.">
        <x-slot:actions>
            @if(auth()->user()->hasRole('dokter'))<a href="{{ route('mcu.paket') }}" class="btn btn-secondary"><x-icon name="layers" class="size-4" /> Paket MCU</a>@endif
            @if(auth()->user()->hasRole('pendaftaran'))<a href="{{ route('mcu.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Daftar peserta</a>@endif
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Peserta" :value="$rekap['peserta']" icon="users" color="indigo" />
        <x-stat label="Belum ada kesimpulan" :value="$rekap['menunggu']" icon="clock" color="amber" />
        <x-stat label="Fit" :value="$rekap['fit']" icon="check" color="emerald" sub="Termasuk fit dengan catatan" />
        <x-stat label="Tidak fit / sementara" :value="$rekap['tidak_fit']" icon="alert" color="rose" />
    </div>

    <div class="card">
        <form class="flex flex-wrap items-end gap-3 border-b border-slate-100 p-4">
            <div><label class="label">Tanggal</label><input type="date" name="tanggal" value="{{ $tanggal->toDateString() }}" class="input py-1.5" onchange="this.form.submit()"></div>
            <div><label class="label">Perusahaan / instansi</label>
                <select name="instansi" class="input py-1.5" onchange="this.form.submit()"><option value="">Semua</option>
                    @foreach($instansi as $i)<option @selected(request('instansi') === $i)>{{ $i }}</option>@endforeach</select></div>
            @if(request('instansi'))
                <a href="{{ route('mcu.rekap', ['instansi' => request('instansi'), 'dari' => $tanggal->copy()->startOfMonth()->toDateString(), 'sampai' => $tanggal->toDateString()]) }}" target="_blank" class="btn btn-secondary ml-auto"><x-icon name="printer" class="size-4" /> Rekap {{ request('instansi') }}</a>
            @endif
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Peserta</th><th>Paket</th><th>Instansi</th><th>Pemeriksaan</th><th>Kesimpulan</th><th>Bayar</th><th></th></tr></thead>
                <tbody>
                @forelse($mcu as $m)
                    @php $k = $m->kunjungan; $pg = $m->progresPenunjang(); @endphp
                    <tr>
                        <td><div class="font-semibold">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $k->pasien->no_rm }} · {{ $k->pasien->jenis_kelamin }} · {{ $k->pasien->umur }}</div></td>
                        <td class="text-sm">{{ $m->paket->nama }}<div class="text-xs text-slate-400">{{ \App\Models\McuPemeriksaan::KEPERLUAN[$m->keperluan] ?? '' }}</div></td>
                        <td class="text-sm">{{ $m->instansi ?? '—' }}@if($m->jabatan)<div class="text-xs text-slate-400">{{ $m->jabatan }}</div>@endif</td>
                        <td class="text-sm">
                            <div @class(['text-emerald-600' => ! empty($m->fisik['td']), 'text-slate-400' => empty($m->fisik['td'])])>{{ empty($m->fisik['td']) ? '○' : '✓' }} Fisik</div>
                            <div @class(['text-emerald-600' => $pg['selesai'] === $pg['total'], 'text-amber-600' => $pg['selesai'] < $pg['total']])>{{ $pg['selesai'] }}/{{ $pg['total'] }} penunjang</div>
                        </td>
                        <td>@if($m->kategori)<x-badge :color="$m->kategoriWarna()">{{ $m->kategoriLabel() }}</x-badge>@else<span class="text-xs text-slate-400">Belum</span>@endif</td>
                        <td>@if($k->pembayaran)<x-badge color="emerald">Lunas</x-badge>@else<x-status :k="$k" />@endif<div class="text-xs text-slate-400">{{ $k->penjamin->nama }}</div></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                @if($m->tervalidasi())<a href="{{ route('mcu.cetak', $m) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="printer" class="size-4" /></a>@endif
                                @if(auth()->user()->hasRole('perawat', 'dokter'))<a href="{{ route('mcu.show', $m) }}" class="btn btn-primary btn-sm">{{ $m->tervalidasi() ? 'Lihat' : 'Periksa' }}</a>@endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="clipboard" text="Belum ada peserta MCU pada tanggal ini." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
