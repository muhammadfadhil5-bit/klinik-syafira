<x-layouts.app title="Pegawai">
    <x-page-header title="Data Pegawai" subtitle="Pegawai outlet aktif, gaji tetap, serta masa berlaku STR/SIP.">
        <x-slot:actions><a href="{{ route('erp.sdm.pegawai.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Pegawai</a></x-slot:actions>
    </x-page-header>
    <div class="card">
        <form class="flex flex-wrap gap-3 border-b border-slate-100 p-4">
            <input name="q" value="{{ request('q') }}" class="input max-w-xs" placeholder="Nama / NIP / jabatan…">
            <select name="status" class="input w-auto" onchange="this.form.submit()"><option value="">Semua status</option>@foreach(\App\Models\Pegawai::STATUS as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
        </form>
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Pegawai</th><th>Jabatan / Unit</th><th>Status</th><th class="text-right">Gaji + Tunjangan</th><th>Izin praktik</th><th></th></tr></thead>
            <tbody>
            @forelse($pegawais as $p)
                <tr @class(['opacity-50' => ! $p->is_active])>
                    <td class="font-semibold">{{ $p->nama }}<div class="font-mono text-xs font-normal text-slate-400">{{ $p->nip ?? '—' }}@if($p->user) · akun {{ $p->user->username }}@endif</div></td>
                    <td>{{ $p->jabatan }}<div class="text-xs text-slate-400">{{ $p->unit }}@if($p->dokter) · jasa medis: {{ $p->dokter->nama }}@endif</div></td>
                    <td><x-badge :color="$p->status === 'tetap' ? 'brand' : ($p->status === 'mitra' ? 'violet' : 'sky')">{{ \App\Models\Pegawai::STATUS[$p->status] }}</x-badge></td>
                    <td class="text-right">{{ rp((float) $p->gaji_pokok + (float) $p->tunjangan) }}</td>
                    <td>@forelse($p->peringatanIzin() as $w)<x-badge color="rose">{{ $w }}</x-badge>@empty @if($p->str_berlaku || $p->sip_berlaku)<x-badge color="emerald">Berlaku</x-badge>@else<span class="text-slate-400">—</span>@endif @endforelse</td>
                    <td class="text-right"><a href="{{ route('erp.sdm.pegawai.edit', $p) }}" class="btn btn-ghost btn-sm"><x-icon name="edit" class="size-4" /></a></td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty icon="users" text="Belum ada data pegawai." /></td></tr>
            @endforelse
            </tbody></table></div>
        @if($pegawais->hasPages())<div class="border-t border-slate-100 p-4">{{ $pegawais->links() }}</div>@endif
    </div>
</x-layouts.app>
