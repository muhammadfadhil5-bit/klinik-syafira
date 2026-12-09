<x-layouts.app title="Ruang & Bed">
    <div x-data="{ modal: {{ $errors->any() ? 'true' : 'false' }}, edit: null, f: {} , buka(r = null) { this.edit = r?.id ?? null; this.f = r ?? { kode: '', nama: '', kelas: '3', tarif_harian: '', jumlah_bed: 2, is_active: true }; this.modal = true } }">
        <x-page-header title="Ruang & Tempat Tidur" :subtitle="'Kapasitas izin outlet: '.($outlet->kapasitas_tt ?? '—').' TT · terpasang '.$ruangs->sum('beds_count').' bed'">
            <x-slot:actions>
                <a href="{{ route('rawat-inap.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Rawat Inap</a>
                <button @click="buka()" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Ruang</button>
            </x-slot:actions>
        </x-page-header>
        <div class="card overflow-x-auto"><table class="table">
            <thead><tr><th>Kode</th><th>Ruang</th><th>Kelas</th><th class="text-right">Tarif / hari</th><th>Bed</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($ruangs as $r)
                <tr><td class="font-mono font-bold text-brand-700">{{ $r->kode }}</td><td>{{ $r->nama }}</td><td>{{ $r->kelasLabel() }}</td><td class="text-right">{{ rp($r->tarif_harian) }}</td>
                    <td><div class="flex flex-wrap gap-1">@foreach($r->beds as $b)<x-badge :color="\App\Models\Bed::STATUS[$b->status][1]">{{ $b->kode }}</x-badge>@endforeach</div></td>
                    <td><x-badge :color="$r->is_active ? 'emerald' : 'slate'">{{ $r->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge></td>
                    <td class="text-right"><button @click='buka({{ json_encode(['id' => $r->id, 'kode' => $r->kode, 'nama' => $r->nama, 'kelas' => $r->kelas, 'tarif_harian' => (float) $r->tarif_harian, 'jumlah_bed' => $r->beds_count, 'is_active' => (bool) $r->is_active]) }})' class="btn btn-ghost btn-sm"><x-icon name="edit" class="size-4" /></button></td></tr>
            @empty
                <tr><td colspan="7"><x-empty icon="layers" text="Belum ada ruang." /></td></tr>
            @endforelse
            </tbody></table></div>

        <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @keydown.escape.window="modal=false">
            <form method="POST" :action="edit ? '{{ url('rawat-inap/ruang') }}/' + edit : '{{ route('rawat-inap.ruang.store') }}'" class="card w-full max-w-lg" @click.outside="modal=false">@csrf
                <template x-if="edit"><input type="hidden" name="_method" value="PUT"></template>
                <div class="card-head"><div class="card-title" x-text="edit ? 'Ubah Ruang' : 'Tambah Ruang'"></div></div>
                <div class="card-body grid gap-4 sm:grid-cols-2">
                    @if($errors->any())<div class="sm:col-span-2 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $errors->first() }}</div>@endif
                    <div><label class="label">Kode</label><input name="kode" x-model="f.kode" class="input" placeholder="mis. MWR"></div>
                    <div><label class="label">Kelas</label><select name="kelas" x-model="f.kelas" class="input">@foreach(\App\Models\Ruang::KELAS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label class="label">Nama ruang</label><input name="nama" x-model="f.nama" class="input" placeholder="mis. Ruang Mawar"></div>
                    <div><label class="label">Tarif kamar / hari</label><input type="number" min="0" name="tarif_harian" x-model="f.tarif_harian" class="input"></div>
                    <div><label class="label">Jumlah bed</label><input type="number" min="1" max="50" name="jumlah_bed" x-model="f.jumlah_bed" class="input"><p class="hint">Bed diberi kode otomatis, mis. MWR-1.</p></div>
                    <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" x-model="f.is_active" class="size-4 rounded border-slate-300 text-brand-600"> Ruang aktif</label>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-4"><button type="button" @click="modal=false" class="btn btn-secondary">Batal</button><button class="btn btn-primary">Simpan</button></div>
            </form>
        </div>
    </div>
</x-layouts.app>
