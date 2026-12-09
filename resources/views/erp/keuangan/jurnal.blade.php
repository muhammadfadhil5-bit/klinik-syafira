<x-layouts.app title="Jurnal Umum">
    <div x-data="{ modal: {{ $errors->any() ? 'true' : 'false' }}, baris: @js(old('baris', [['akun_id' => '', 'debit' => '', 'kredit' => ''], ['akun_id' => '', 'debit' => '', 'kredit' => '']])),
        get d() { return this.baris.reduce((s, b) => s + (+b.debit || 0), 0) }, get k() { return this.baris.reduce((s, b) => s + (+b.kredit || 0), 0) } }">
        <x-page-header title="Jurnal Umum" subtitle="Jurnal otomatis dari kasir, persediaan, pembelian, piutang, gaji, dan aset — ditambah jurnal manual.">
            @if(auth()->user()->hasRole('keuangan'))
                <x-slot:actions><button @click="modal=true" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Jurnal Manual</button></x-slot:actions>
            @endif
        </x-page-header>
        <x-erp.filter :dari="$dari" :sampai="$sampai" :label="$label">
            <div><label class="label">Sumber</label><select name="sumber" class="input w-auto"><option value="">Semua</option>
                @foreach(\App\Models\Jurnal::SUMBER as $k => $v)<option value="{{ $k }}" @selected(request('sumber') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div><label class="label">Cari</label><input name="q" value="{{ request('q') }}" class="input" placeholder="No. jurnal / keterangan"></div>
        </x-erp.filter>

        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Tanggal / No.</th><th>Keterangan</th><th>Akun</th><th class="text-right">Debit</th><th class="text-right">Kredit</th></tr></thead>
                <tbody>
                @forelse($jurnals as $j)
                    @foreach($j->details as $i => $d)
                        <tr @class(['border-t-2 border-slate-200' => $i === 0])>
                            @if($i === 0)
                                <td rowspan="{{ $j->details->count() }}" class="align-top whitespace-nowrap"><div class="font-semibold">{{ $j->tanggal->translatedFormat('d M Y') }}</div>
                                    <div class="font-mono text-xs text-slate-500">{{ $j->no_jurnal }}</div><x-badge class="mt-1">{{ \App\Models\Jurnal::SUMBER[$j->sumber] ?? $j->sumber }}</x-badge></td>
                                <td rowspan="{{ $j->details->count() }}" class="align-top">{{ $j->keterangan }}<div class="text-xs text-slate-400">{{ $j->user?->name ?? 'Sistem' }}</div></td>
                            @endif
                            <td @class(['pl-10' => (float) $d->kredit > 0])><span class="font-mono text-xs text-slate-500">{{ $d->akun->kode }}</span> {{ $d->akun->nama }}
                                @if($d->keterangan)<div class="text-xs text-slate-400">{{ $d->keterangan }}</div>@endif</td>
                            <td class="text-right">{{ (float) $d->debit ? rp($d->debit) : '' }}</td>
                            <td class="text-right">{{ (float) $d->kredit ? rp($d->kredit) : '' }}</td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="5"><x-empty icon="book" text="Belum ada jurnal pada periode ini." /></td></tr>
                @endforelse
                </tbody>
            </table>
            @if($jurnals->hasPages())<div class="border-t border-slate-100 p-4">{{ $jurnals->links() }}</div>@endif
        </div>

        <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @keydown.escape.window="modal=false">
            <form method="POST" class="card w-full max-w-3xl" @click.outside="modal=false">
                @csrf
                <div class="card-head"><div class="card-title">Jurnal Manual</div><button type="button" @click="modal=false" class="text-slate-400"><x-icon name="x" class="size-5" /></button></div>
                <div class="card-body space-y-4">
                    @if($errors->any())<div class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $errors->first() }}</div>@endif
                    <div class="grid gap-4 sm:grid-cols-[180px_1fr]">
                        <x-field name="tanggal" label="Tanggal" type="date" :value="today()->format('Y-m-d')" required />
                        <x-field name="keterangan" label="Keterangan" required placeholder="mis. Bayar listrik bulan ini" />
                    </div>
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-xs text-slate-500"><th class="pb-1">Akun</th><th class="w-36 pb-1">Debit</th><th class="w-36 pb-1">Kredit</th><th></th></tr></thead>
                        <tbody>
                        <template x-for="(b, i) in baris" :key="i">
                            <tr>
                                <td class="py-1 pr-2"><select :name="`baris[${i}][akun_id]`" x-model="b.akun_id" class="input"><option value="">— pilih akun —</option>
                                    @foreach($akuns as $a)<option value="{{ $a->id }}">{{ $a->kode }} · {{ $a->nama }}</option>@endforeach</select></td>
                                <td class="py-1 pr-2"><input type="number" step="0.01" min="0" :name="`baris[${i}][debit]`" x-model="b.debit" @input="b.debit && (b.kredit='')" class="input text-right"></td>
                                <td class="py-1 pr-2"><input type="number" step="0.01" min="0" :name="`baris[${i}][kredit]`" x-model="b.kredit" @input="b.kredit && (b.debit='')" class="input text-right"></td>
                                <td><button type="button" @click="baris.length > 2 && baris.splice(i, 1)" class="text-slate-400 hover:text-rose-600"><x-icon name="trash" class="size-4" /></button></td>
                            </tr>
                        </template>
                        </tbody>
                        <tfoot><tr class="font-bold"><td class="pt-2"><button type="button" @click="baris.push({ akun_id: '', debit: '', kredit: '' })" class="btn btn-ghost btn-sm"><x-icon name="plus" class="size-4" /> Baris</button></td>
                            <td class="pt-2 text-right" x-text="rupiah(d)"></td><td class="pt-2 text-right" x-text="rupiah(k)"></td><td></td></tr></tfoot>
                    </table>
                    <p class="text-sm" :class="Math.abs(d - k) < 0.01 && d > 0 ? 'text-emerald-600' : 'text-rose-600'"
                       x-text="Math.abs(d - k) < 0.01 && d > 0 ? 'Seimbang ✓' : 'Debit dan kredit harus sama (selisih ' + rupiah(Math.abs(d - k)) + ')'"></p>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-4"><button type="button" @click="modal=false" class="btn btn-secondary">Batal</button>
                    <button class="btn btn-primary" :disabled="Math.abs(d - k) >= 0.01 || d <= 0">Simpan Jurnal</button></div>
            </form>
        </div>
    </div>
</x-layouts.app>
