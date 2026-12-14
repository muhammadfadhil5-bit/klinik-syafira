<x-layouts.app title="Paket MCU">
    <a href="{{ route('mcu.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> Medical Check-up</a>
    <x-page-header title="Paket MCU" subtitle="Harga di sini adalah harga umum. Harga khusus perusahaan/asuransi diatur lewat kelompok tarif penjaminnya (Master → Penjamin → Tarif)." />

    <div class="grid gap-6 xl:grid-cols-2">
        @foreach($pakets->push(new \App\Models\Tindakan(['is_active' => true])) as $pk)
            @php $baru = ! $pk->exists; $isi = $pk->exists ? $pk->paketItems->pluck('id')->all() : []; @endphp
            <form method="POST" action="{{ $baru ? route('mcu.paket.store') : route('mcu.paket.update', $pk) }}" class="card">
                @csrf @unless($baru) @method('PUT') @endunless
                <div class="card-head"><div class="card-title">{{ $baru ? 'Paket baru' : $pk->nama }}</div>@unless($baru)@unless($pk->is_active)<x-badge color="slate">Nonaktif</x-badge>@endunless @endunless</div>
                <div class="card-body space-y-4">
                    <div class="grid grid-cols-3 gap-3">
                        <x-field name="kode" label="Kode" :value="$pk->kode" required placeholder="MCU-01" />
                        <x-field name="nama" label="Nama paket" :value="$pk->nama" required class="col-span-2" placeholder="mis. MCU Karyawan Basic" />
                        <x-field name="tarif" label="Harga umum (Rp)" type="number" min="0" :value="$pk->tarif !== null ? (int) $pk->tarif : null" required class="col-span-2" />
                        <label class="mt-7 flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="rounded text-brand-600" @checked($pk->is_active)> Aktif</label>
                    </div>
                    <div>
                        <span class="label">Isi pemeriksaan (selain pemeriksaan fisik)</span>
                        <div class="grid max-h-64 gap-1.5 overflow-y-auto sm:grid-cols-2">
                            @foreach($katalog as $t)
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm ring-1 ring-slate-200 has-checked:bg-brand-50 has-checked:ring-brand-300">
                                    <input type="checkbox" name="items[]" value="{{ $t->id }}" class="rounded text-brand-600" @checked(in_array($t->id, $isi, true))>
                                    <span class="flex-1">{{ $t->nama }}</span><span class="text-[10px] font-semibold uppercase text-slate-400">{{ $t->jenis_penunjang }}</span>
                                </label>
                            @endforeach
                        </div>
                        @if($katalog->isEmpty())<p class="text-sm text-slate-500">Belum ada pemeriksaan lab/radiologi di master tindakan.</p>@endif
                    </div>
                </div>
                <div class="flex justify-end border-t border-slate-100 p-4"><button class="btn {{ $baru ? 'btn-primary' : 'btn-secondary' }}">{{ $baru ? 'Buat paket' : 'Simpan' }}</button></div>
            </form>
        @endforeach
    </div>
</x-layouts.app>
