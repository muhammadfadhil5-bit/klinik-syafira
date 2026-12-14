<x-layouts.app :title="$cfg['title']">
    @php
        $fields = collect($cfg['fields']);
        $blank = $fields->mapWithKeys(fn ($f) => [$f['name'] => ($f['type'] ?? null) === 'toggle' ? $f['name'] === 'is_active' : (($f['type'] ?? null) === 'select' ? (string) array_key_first($f['options']) : (str_starts_with($f['name'], 'persen_') && is_string($f['rules']) && str_starts_with($f['rules'], 'required') ? '0' : ''))]);
        $show = function ($item, $f) {
            $v = data_get($item, $f['display'] ?? $f['name']);
            return match ($f['type'] ?? null) {
                'money' => $v === null ? '—' : 'Rp '.number_format($v, 0, ',', '.'),
                'select' => isset($f['display']) ? ($v ?? '—') : ($f['options'][$v] ?? $v),
                default => $v ?? '—',
            };
        };
    @endphp
    <div x-data="{ modal: false, editing: null, form: {}, open(item = null) { this.editing = item?.id ?? null; this.form = item ? { ...item } : @js($blank); this.modal = true } }">
        <x-page-header :title="$cfg['title']" subtitle="Data master">
            <x-slot:actions><button @click="open()" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah</button></x-slot:actions>
        </x-page-header>

        <div class="card">
            <form class="border-b border-slate-100 p-4"><div class="relative max-w-sm"><x-icon name="search" class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" /><input name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Cari…"></div></form>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr>@foreach($fields->where('list', '!==', false) as $f)<th>{{ $f['label'] }}</th>@endforeach<th></th></tr></thead>
                    <tbody>
                    @forelse($items as $item)
                        <tr>
                            @foreach($fields->where('list', '!==', false) as $f)
                                <td>
                                    @if(($f['type'] ?? null) === 'toggle')
                                        <x-badge :color="$item->{$f['name']} ? 'emerald' : 'slate'">{{ $item->{$f['name']} ? 'Aktif' : 'Nonaktif' }}</x-badge>
                                    @elseif($f['name'] === 'warna')
                                        <span class="inline-flex items-center gap-2"><span class="size-4 rounded bg-{{ $item->warna }}-500"></span>{{ ucfirst($item->warna) }}</span>
                                    @elseif($f['name'] === 'kode')
                                        <span class="font-mono font-bold text-brand-700">{{ $item->kode }}</span>
                                    @else
                                        {{ $show($item, $f) }}
                                    @endif
                                </td>
                            @endforeach
                            <td class="text-right">
                                <div class="flex justify-end gap-1">
                                    @if(isset($cfg['aksi']) && ! (isset($cfg['aksi']['kecuali']) && ($cfg['aksi']['kecuali'])($item)))<a href="{{ route($cfg['aksi']['route'], $item) }}" class="btn btn-secondary btn-sm">{{ $cfg['aksi']['label'] }}</a>@endif
                                    <button @click='open(@json($fields->mapWithKeys(fn ($f) => [$f["name"] => ($f["type"] ?? null) === "toggle" ? (bool) $item->{$f["name"]} : (string) ($item->{$f["name"]} ?? "")])->put("id", $item->id)))' class="btn btn-ghost btn-sm"><x-icon name="edit" class="size-4" /></button>
                                    <form method="POST" action="{{ route('master.destroy', [$cfg['entity'], $item->id]) }}" onsubmit="return confirm('Hapus data ini?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-rose-600"><x-icon name="trash" class="size-4" /></button></form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $fields->count() + 1 }}"><x-empty /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($items->hasPages())<div class="border-t border-slate-100 p-4">{{ $items->links() }}</div>@endif
        </div>

        {{-- Modal --}}
        <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @keydown.escape.window="modal=false">
            <form method="POST" :action="editing ? '{{ url('master/'.$cfg['entity']) }}/' + editing : '{{ route('master.store', $cfg['entity']) }}'" class="card w-full max-w-lg" @click.outside="modal=false" x-transition>
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <div class="card-head"><div class="card-title" x-text="(editing ? 'Ubah ' : 'Tambah ') + @js($cfg['title'])"></div><button type="button" @click="modal=false" class="text-slate-400"><x-icon name="x" class="size-5" /></button></div>
                <div class="card-body grid gap-4 sm:grid-cols-2">
                    @foreach($fields as $f)
                        @php $t = $f['type'] ?? 'text'; @endphp
                        <div class="{{ in_array($f['name'], ['nama']) ? 'sm:col-span-2' : '' }}">
                            @if($t === 'toggle')
                                <label class="mt-7 flex items-center gap-2 text-sm font-medium"><input type="hidden" name="{{ $f['name'] }}" value="0"><input type="checkbox" name="{{ $f['name'] }}" value="1" x-model="form.{{ $f['name'] }}" class="size-4 rounded border-slate-300 text-brand-600"> {{ $f['label'] }}</label>
                            @else
                                <label class="label">{{ $f['label'] }}</label>
                                @if($t === 'select')
                                    <select name="{{ $f['name'] }}" x-model="form.{{ $f['name'] }}" class="input">@foreach($f['options'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                                @else
                                    <input name="{{ $f['name'] }}" x-model="form.{{ $f['name'] }}" type="{{ $t === 'money' ? 'number' : 'text' }}" class="input">
                                @endif
                                @isset($f['hint'])<p class="hint">{{ $f['hint'] }}</p>@endisset
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-4"><button type="button" @click="modal=false" class="btn btn-secondary">Batal</button><button class="btn btn-primary">Simpan</button></div>
            </form>
        </div>
    </div>
</x-layouts.app>
