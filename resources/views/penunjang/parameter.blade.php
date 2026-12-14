<x-layouts.app :title="'Parameter — '.$tindakan->nama">
    @php
        $init = old('parameter') ? array_values(old('parameter')) : $tindakan->parameters->map(fn ($p) => [
            'id' => $p->id, 'nama' => $p->nama, 'satuan' => $p->satuan, 'rujukan_min' => $p->rujukan_min, 'rujukan_max' => $p->rujukan_max, 'rujukan_teks' => $p->rujukan_teks, 'loinc' => $p->loinc,
        ])->values()->all();
    @endphp
    <x-page-header :title="'Parameter — '.$tindakan->nama" subtitle="Isi satuan & nilai rujukan; hasil di luar rujukan otomatis diberi tanda H / L.">
        <x-slot:actions><a href="{{ route('master.index', 'tindakan') }}" class="btn btn-secondary">Kembali</a></x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ route('penunjang.parameter.simpan', $tindakan) }}" class="card" x-data="{ rows: @js($init) }">
        @csrf @method('PUT')
        {{-- Kode untuk SATUSEHAT --}}
        <div class="grid gap-4 p-4 md:grid-cols-2">
            <x-field name="loinc" label="LOINC pemeriksaan (khusus panel, mis. darah rutin)" :value="$tindakan->loinc" />
            <x-field name="spesimen" label="Jenis sampel" type="select" :options="['' => '— belum diisi —', 'darah' => 'Darah (termasuk serum)', 'urine' => 'Urine']" :value="$tindakan->spesimen" />
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Parameter</th><th class="w-28">Satuan</th><th class="w-28">LOINC</th><th class="w-28">Min</th><th class="w-28">Maks</th><th>Rujukan teks (opsional)</th><th></th></tr></thead>
                <tbody>
                    <template x-for="(r, i) in rows" :key="i">
                        <tr>
                            <td><input type="hidden" :name="`parameter[${i}][id]`" :value="r.id"><input :name="`parameter[${i}][nama]`" x-model="r.nama" class="input py-1.5" required placeholder="mis. Hemoglobin"></td>
                            <td><input :name="`parameter[${i}][satuan]`" x-model="r.satuan" class="input py-1.5" placeholder="g/dL"></td>
                            <td><input :name="`parameter[${i}][loinc]`" x-model="r.loinc" class="input py-1.5" placeholder="718-7"></td>
                            <td><input type="number" step="any" :name="`parameter[${i}][rujukan_min]`" x-model="r.rujukan_min" class="input py-1.5"></td>
                            <td><input type="number" step="any" :name="`parameter[${i}][rujukan_max]`" x-model="r.rujukan_max" class="input py-1.5"></td>
                            <td><input :name="`parameter[${i}][rujukan_teks]`" x-model="r.rujukan_teks" class="input py-1.5" placeholder="mis. Negatif"></td>
                            <td><button type="button" @click="rows.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button></td>
                        </tr>
                    </template>
                    <tr x-show="!rows.length"><td colspan="7" class="text-sm text-slate-400">Belum ada parameter — hasil diisi sebagai satu nilai bebas.</td></tr>
                </tbody>
            </table>
        </div>
        @if($errors->any())<div class="px-4 text-sm text-rose-600">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <div class="flex items-center justify-between gap-3 border-t border-slate-100 p-4">
            <button type="button" @click="rows.push({ id: null, nama: '', satuan: '', loinc: '', rujukan_min: null, rujukan_max: null, rujukan_teks: '' })" class="btn btn-secondary"><x-icon name="plus" class="size-4" /> Tambah parameter</button>
            <button class="btn btn-primary">Simpan</button>
        </div>
    </form>
</x-layouts.app>
