<x-layouts.app title="Log Aktivitas">
    <x-page-header title="Log Aktivitas Pengguna" subtitle="Seluruh aktivitas: login, halaman yang dibuka, aksi, dan perubahan data (sebelum → sesudah). Log tidak dapat diubah atau dihapus." />
    @include('audit._tab')
    @component('audit._filter', compact('dari', 'sampai', 'outlets'))
        <div><label class="label">Pengguna</label><select name="user_id" class="input w-auto"><option value="">Semua</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(request('user_id') == $u->id)>{{ $u->name }} ({{ $u->roleLabel() }})</option>@endforeach</select></div>
        <div><label class="label">Kategori</label><select name="kategori" class="input w-auto"><option value="">Semua</option>@foreach(\App\Models\AuditLog::KATEGORI as $k => $l)<option value="{{ $k }}" @selected(request('kategori') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">Objek</label><input name="objek" value="{{ request('objek') }}" class="input w-32" placeholder="mis. Pasien"></div>
        <div><label class="label">Cari</label><input name="q" value="{{ request('q') }}" class="input w-40" placeholder="keterangan / IP"></div>
        <a href="{{ route('audit.ekspor', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="size-4" /> CSV</a>
    @endcomponent

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Objek / halaman</th><th>Perubahan</th><th>IP</th><th></th></tr></thead>
            <tbody>
            @forelse($logs as $l)
                @php $warna = ['auth' => 'sky', 'data' => 'violet', 'request' => 'slate', 'sistem' => 'amber'][$l->kategori] ?? 'slate'; @endphp
                <tr @class(['bg-rose-50/40' => in_array($l->aksi, ['dihapus', 'login_gagal'], true)])>
                    <td class="whitespace-nowrap text-xs">{{ $l->created_at->format('d/m/Y H:i:s') }}<div class="font-mono text-slate-400">{{ $outlets->firstWhere('id', $l->outlet_id)?->kode }}</div></td>
                    <td class="text-sm">{{ $l->user_nama ?? '—' }}</td>
                    <td><x-badge :color="$l->aksi === 'dihapus' || $l->aksi === 'login_gagal' ? 'rose' : $warna">{{ str_replace('_', ' ', $l->aksi) }}</x-badge></td>
                    <td class="text-sm">{{ $l->objek_tipe ? $l->objekLabel() : '' }}<div class="max-w-xs truncate text-xs text-slate-500">{{ $l->keterangan }}</div></td>
                    <td class="max-w-sm text-xs">
                        @if($l->kategori === 'data' && $l->aksi === 'diubah')
                            @foreach(array_slice($l->sesudah ?? [], 0, 3, true) as $k => $v)
                                <div class="truncate"><span class="text-slate-500">{{ $k }}:</span> <span class="text-rose-600 line-through">{{ is_scalar($l->sebelum[$k] ?? null) ? \Illuminate\Support\Str::limit((string) $l->sebelum[$k], 30) : json_encode($l->sebelum[$k] ?? null) }}</span> → <span class="text-emerald-700">{{ is_scalar($v) ? \Illuminate\Support\Str::limit((string) $v, 30) : \Illuminate\Support\Str::limit(json_encode($v), 30) }}</span></div>
                            @endforeach
                            @if(count($l->sesudah ?? []) > 3)<div class="text-slate-400">+{{ count($l->sesudah) - 3 }} kolom</div>@endif
                        @endif
                    </td>
                    <td class="font-mono text-xs">{{ $l->ip }}</td>
                    <td><a href="{{ route('audit.detail', $l) }}" class="btn btn-ghost btn-sm"><x-icon name="eye" class="size-4" /></a></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty icon="activity" text="Tidak ada aktivitas sesuai filter." /></td></tr>
            @endforelse
            </tbody>
        </table>
        @if($logs->hasPages())<div class="border-t border-slate-100 p-4">{{ $logs->links() }}</div>@endif
    </div>
</x-layouts.app>
