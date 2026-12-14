<x-layouts.app title="Detail Log Audit">
    <a href="{{ url()->previous() }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Kembali</a>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-head"><div class="card-title">Log #{{ $log->id }} — {{ str_replace('_', ' ', $log->aksi) }}</div><span class="text-xs text-slate-500">{{ \App\Models\AuditLog::KATEGORI[$log->kategori] ?? $log->kategori }}</span></div>
            <div class="card-body space-y-4 text-sm">
                <dl class="grid grid-cols-[8rem_1fr] gap-y-1.5">
                    <dt class="text-slate-500">Waktu</dt><dd>{{ $log->created_at->translatedFormat('l, d F Y H:i:s') }}</dd>
                    <dt class="text-slate-500">Pengguna</dt><dd>{{ $log->user_nama ?? '—' }} @if($log->user)<span class="text-xs text-slate-400">· {{ $log->user->roleLabel() }}</span>@endif</dd>
                    <dt class="text-slate-500">Outlet</dt><dd>{{ $log->outlet?->kode }} {{ $log->outlet?->nama }}</dd>
                    <dt class="text-slate-500">Objek</dt><dd>{{ $log->objekLabel() }}</dd>
                    <dt class="text-slate-500">Keterangan</dt><dd>{{ $log->keterangan ?? '—' }}</dd>
                    <dt class="text-slate-500">Request</dt><dd class="font-mono text-xs">{{ $log->url }}</dd>
                    <dt class="text-slate-500">IP / perangkat</dt><dd class="text-xs"><span class="font-mono">{{ $log->ip }}</span> · {{ $log->user_agent }}</dd>
                </dl>
                @if($log->sebelum || $log->sesudah)
                    <table class="w-full text-xs">
                        <thead><tr class="text-left text-slate-500"><th class="py-1">Kolom</th><th>Sebelum</th><th>Sesudah</th></tr></thead>
                        <tbody>
                        @foreach(array_unique(array_merge(array_keys($log->sebelum ?? []), array_keys($log->sesudah ?? []))) as $k)
                            <tr class="border-t border-slate-100 align-top"><td class="py-1 pr-3 font-semibold">{{ $k }}</td>
                                <td class="pr-3 text-rose-700 break-all">{{ is_scalar($log->sebelum[$k] ?? null) ? $log->sebelum[$k] : json_encode($log->sebelum[$k] ?? null, JSON_UNESCAPED_UNICODE) }}</td>
                                <td class="text-emerald-700 break-all">{{ is_scalar($log->sesudah[$k] ?? null) ? $log->sesudah[$k] : json_encode($log->sesudah[$k] ?? null, JSON_UNESCAPED_UNICODE) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-head"><div class="card-title">Riwayat objek ini</div></div>
            <div class="divide-y divide-slate-100">
                @forelse($riwayat as $r)
                    <a href="{{ route('audit.detail', $r) }}" @class(['block px-5 py-2.5 text-sm hover:bg-slate-50', 'bg-brand-50' => $r->is($log)])>
                        <div class="font-semibold">{{ str_replace('_', ' ', $r->aksi) }}</div>
                        <div class="text-xs text-slate-500">{{ $r->created_at->format('d/m/Y H:i') }} · {{ $r->user_nama }}</div>
                    </a>
                @empty
                    <div class="px-5 py-4 text-sm text-slate-500">—</div>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
