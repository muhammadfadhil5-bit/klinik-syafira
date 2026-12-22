<x-layouts.app title="Kepesertaan">
    <x-page-header title="Kepesertaan" subtitle="Tambah dan ubah data peserta. Semua pasien yang pernah terdaftar di klinik.">
        <x-slot:actions><a href="{{ route('pasien.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Peserta Baru</a></x-slot:actions>
    </x-page-header>

    <div class="card">
        <form class="flex flex-wrap gap-3 border-b border-slate-100 p-4">
            <div class="relative min-w-60 flex-1">
                <x-icon name="search" class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                <input name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Cari nama, No. RM, NIK, atau no. kartu…">
            </div>
            <select name="jk" class="input w-auto"><option value="">Semua JK</option><option value="L" @selected(request('jk')=='L')>Laki-laki</option><option value="P" @selected(request('jk')=='P')>Perempuan</option></select>
            <select name="penjamin_id" class="input w-auto"><option value="">Semua penjamin</option>@foreach($penjamins as $p)<option value="{{ $p->id }}" @selected(request('penjamin_id')==$p->id)>{{ $p->nama }}</option>@endforeach</select>
            <button class="btn btn-secondary">Filter</button>
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>No. RM</th><th>Nama Pasien</th><th>Umur</th><th>Alamat</th><th>Penjamin</th><th class="text-center">Kunjungan</th><th></th></tr></thead>
                <tbody>
                @forelse($pasiens as $p)
                    <tr>
                        <td><span class="font-mono font-bold text-brand-700">{{ $p->no_rm }}</span></td>
                        <td>
                            <div class="flex items-center gap-3">
                                <span class="grid size-8 place-items-center rounded-full text-xs font-bold {{ $p->jenis_kelamin == 'L' ? 'bg-sky-100 text-sky-700' : 'bg-pink-100 text-pink-700' }}">{{ $p->jenis_kelamin }}</span>
                                <div><a href="{{ route('pasien.show', $p) }}" class="font-semibold text-slate-800 hover:text-brand-700">{{ $p->nama }}</a><div class="text-xs text-slate-400">{{ $p->nik ?: 'NIK —' }}</div></div>
                            </div>
                        </td>
                        <td>{{ $p->umur }}@if($p->perluDilengkapi()) <x-badge color="amber">Data lama, perlu dilengkapi</x-badge>@endif</td>
                        <td class="max-w-56 truncate text-slate-500">{{ $p->alamat }}</td>
                        <td><x-badge :color="$p->penjamin?->jenis === 'bpjs' ? 'emerald' : 'slate'">{{ $p->penjamin?->nama ?? '—' }}</x-badge></td>
                        <td class="text-center">{{ $p->kunjungans_count }}</td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <a href="{{ route('pasien.show', $p) }}" class="btn btn-ghost btn-sm" title="Detail"><x-icon name="eye" class="size-4" /></a>
                                <a href="{{ route('pasien.edit', $p) }}" class="btn btn-ghost btn-sm" title="Ubah"><x-icon name="edit" class="size-4" /></a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="users" text="Pasien tidak ditemukan." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($pasiens->hasPages())<div class="border-t border-slate-100 p-4">{{ $pasiens->links() }}</div>@endif
    </div>
</x-layouts.app>
