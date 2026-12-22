<x-layouts.app title="Ambulans">
    <x-page-header title="Ambulans" subtitle="Papan penugasan armada: panggilan, perjalanan, waktu tanggap & tagihan.">
        <x-slot:actions><a href="{{ route('ambulans.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Panggilan baru</a></x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Armada siap" :value="$rekap['siap'].' / '.$rekap['armada']" icon="refresh" color="emerald" />
        <x-stat label="Tugas selesai bulan ini" :value="$rekap['tugas_bulan_ini']" icon="check" color="sky" />
        <x-stat label="Jarak tempuh bulan ini" :value="number_format($rekap['km_bulan_ini'], 0, ',', '.').' km'" icon="chart" color="indigo" />
        <x-stat label="Rata-rata waktu tanggap" :value="$rekap['tanggap'] === null ? '—' : $rekap['tanggap'].' menit'" icon="clock" color="rose" :sub="'Gawat darurat · target ≤ '.\App\Models\AmbulansTugas::TARGET_TANGGAP.' menit'" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                    @foreach(['aktif' => 'Tugas berjalan', 'selesai' => 'Selesai 7 hari terakhir'] as $kode => $l)
                        <a href="{{ route('ambulans.index', ['tab' => $kode]) }}" @class(['rounded-lg px-3 py-1.5', 'bg-white text-brand-700 shadow-sm' => $tab === $kode, 'text-slate-500' => $tab !== $kode])>{{ $l }}</a>
                    @endforeach
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Tugas</th><th>Pasien</th><th>Rute</th><th>Armada</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($tugas as $t)
                        <tr @class(['bg-rose-50/50' => $t->darurat && $t->aktif()])>
                            <td class="whitespace-nowrap text-sm"><div class="font-mono text-xs font-bold">{{ $t->no_tugas }}</div>
                                <div>{{ \App\Models\AmbulansTugas::JENIS[$t->jenis] }}</div>
                                @if($t->darurat)<x-badge color="rose">Darurat</x-badge>@endif</td>
                            <td><div class="font-semibold">{{ $t->pasien->nama }}</div><div class="text-xs text-slate-400">RM {{ $t->pasien->no_rm }}</div></td>
                            <td class="max-w-xs text-sm">{{ \Illuminate\Support\Str::limit($t->alamat_jemput, 40) }}<div class="text-xs text-slate-500">→ {{ \Illuminate\Support\Str::limit($t->tujuan, 40) }}</div></td>
                            <td class="text-sm">{{ $t->ambulans?->label() ?? '—' }}@if($t->jarak() !== null)<div class="text-xs text-slate-500">{{ $t->jarak() }} km</div>@endif</td>
                            <td>
                                <x-badge :color="\App\Models\AmbulansTugas::STATUS[$t->status][1]">{{ \App\Models\AmbulansTugas::STATUS[$t->status][0] }}</x-badge>
                                <div class="mt-1 text-xs text-slate-500">{{ $t->diminta_at->format('d/m H:i') }}@if($t->waktuTanggap() !== null) · tanggap {{ $t->waktuTanggap() }}′@endif</div>
                                @if($t->lewatTarget())<div class="text-[11px] font-semibold text-rose-600">Melewati target tanggap</div>@endif
                            </td>
                            <td class="text-right"><a href="{{ route('ambulans.show', $t) }}" class="btn btn-primary btn-sm">{{ $t->aktif() ? 'Kelola' : 'Lihat' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="refresh" text="{{ $tab === 'aktif' ? 'Tidak ada tugas ambulans berjalan.' : 'Belum ada tugas selesai dalam 7 hari terakhir.' }}" /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><div class="card-title">Armada</div>@if(auth()->user()->hasRole('admin_outlet'))<a href="{{ route('master.index', 'ambulans') }}" class="text-xs font-semibold text-brand-600">Kelola</a>@endif</div>
            <div class="divide-y divide-slate-100">
                @forelse($armada as $a)
                    <div class="flex items-center gap-3 px-5 py-3">
                        <div class="min-w-0 flex-1"><div class="text-sm font-semibold">{{ $a->label() }}</div><div class="text-xs text-slate-400">{{ \App\Models\Ambulans::JENIS[$a->jenis] }} · {{ number_format($a->odometer, 0, ',', '.') }} km</div></div>
                        <x-badge :color="\App\Models\Ambulans::STATUS[$a->status][1]">{{ \App\Models\Ambulans::STATUS[$a->status][0] }}</x-badge>
                        @if($a->status !== 'bertugas')
                            <form method="POST" action="{{ route('ambulans.armada', $a) }}">@csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ $a->status === 'siap' ? 'servis' : 'siap' }}">
                                <button class="text-xs font-semibold text-slate-500 hover:text-brand-700">{{ $a->status === 'siap' ? 'Servis' : 'Siap' }}</button></form>
                        @endif
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-slate-400">Belum ada armada. Admin menambahkannya di Data Master → Armada Ambulans.</p>
                @endforelse
                @error('status')<p class="error px-5 pb-3">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>
</x-layouts.app>
