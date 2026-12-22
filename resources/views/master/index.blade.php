<x-layouts.app :title="$cfg['title']">
    @php
        $fields = collect($cfg['fields']);
        $blank = $fields->mapWithKeys(fn ($f) => [$f['name'] => array_key_exists('default', $f) ? (string) $f['default'] : (($f['type'] ?? null) === 'toggle' ? $f['name'] === 'is_active' : (($f['type'] ?? null) === 'select' ? (string) array_key_first($f['options']) : (str_starts_with($f['name'], 'persen_') && is_string($f['rules']) && str_starts_with($f['rules'], 'required') ? '0' : '')))]);
        $toggles = $fields->where('type', 'toggle')->pluck('name');
        // Validasi gagal: buka lagi modal dengan isian terakhir agar tidak perlu mengetik ulang
        $lama = $errors->any() && old('_entitas') === $cfg['entity']
            ? collect(old())->only($fields->pluck('name'))->map(fn ($v, $k) => $toggles->contains($k) ? (bool) $v : (string) $v)->all()
            : null;
        $lebar = $fields->count() > 8;
        $show = function ($item, $f) {
            $v = data_get($item, $f['display'] ?? $f['name']);
            return match ($f['type'] ?? null) {
                'money' => $v === null ? '—' : 'Rp '.number_format($v, 0, ',', '.'),
                'select' => isset($f['display']) ? ($v ?? '—') : ($f['options'][$v] ?? $v),
                default => $v ?? '—',
            };
        };
    @endphp
    <div x-data="{ modal: @js($lama !== null), editing: @js($lama !== null ? (old('_editing') ?: null) : null), form: @js($lama !== null ? array_merge($blank->all(), $lama) : (object) []), open(item = null) { this.editing = item?.id ?? null; this.form = item ? { ...item } : @js($blank); this.modal = true } }">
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
            <form method="POST" :action="editing ? '{{ url('master/'.$cfg['entity']) }}/' + editing : '{{ route('master.store', $cfg['entity']) }}'" class="card flex max-h-[92vh] w-full flex-col {{ $lebar ? 'max-w-2xl' : 'max-w-lg' }}" @click.outside="modal=false" x-transition>
                @csrf
                <input type="hidden" name="_entitas" value="{{ $cfg['entity'] }}">
                <input type="hidden" name="_editing" :value="editing ?? ''">
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <div class="card-head"><div class="card-title" x-text="(editing ? 'Ubah ' : 'Tambah ') + @js($cfg['title'])"></div><button type="button" @click="modal=false" class="text-slate-400"><x-icon name="x" class="size-5" /></button></div>
                <div class="card-body grid flex-1 gap-4 overflow-y-auto sm:grid-cols-2">
                    @if($lama !== null)
                        <div class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 sm:col-span-2"><ul class="list-disc pl-4">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                    @endif
                    @foreach($fields as $f)
                        @php $t = $f['type'] ?? 'text'; @endphp
                        @isset($f['bagian'])
                            <div class="border-t border-slate-100 pt-3 sm:col-span-2">
                                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $f['bagian'] }}</div>
                                @isset($f['keterangan'])<p class="hint">{{ $f['keterangan'] }}</p>@endisset
                            </div>
                        @endisset
                        <div class="{{ in_array($f['name'], ['nama']) ? 'sm:col-span-2' : '' }}">
                            @if($t === 'toggle')
                                <label class="mt-7 flex items-center gap-2 text-sm font-medium"><input type="hidden" name="{{ $f['name'] }}" value="0"><input type="checkbox" name="{{ $f['name'] }}" value="1" x-model="form.{{ $f['name'] }}" class="size-4 rounded border-slate-300 text-brand-600"> {{ $f['label'] }}</label>
                            @else
                                <label class="label">{{ $f['label'] }}</label>
                                @if($t === 'select')
                                    <select name="{{ $f['name'] }}" x-model="form.{{ $f['name'] }}" class="input">@foreach($f['options'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                                @else
                                    <input name="{{ $f['name'] }}" x-model="form.{{ $f['name'] }}" type="{{ in_array($t, ['money', 'number']) ? 'number' : 'text' }}" @if(in_array($t, ['money', 'number'])) min="0" step="any" @endif placeholder="{{ $f['placeholder'] ?? '' }}" @class(['input', 'border-rose-400' => $lama !== null && $errors->has($f['name'])])>
                                    @error($f['name'])@if($lama !== null)<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@endif @enderror
                                @endif
                                @isset($f['hint'])<p class="hint">{{ $f['hint'] }}</p>@endisset
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="flex shrink-0 justify-end gap-2 border-t border-slate-100 px-5 py-4"><button type="button" @click="modal=false" class="btn btn-secondary">Batal</button><button class="btn btn-primary">Simpan</button></div>
            </form>
        </div>
    </div>
</x-layouts.app>
