@php
    $judul = \App\Models\OrderPenunjang::JENIS[$jenis];
    $k = $order->kunjungan; $p = $k->pasien;
    [$sl, $sc] = \App\Models\OrderPenunjang::STATUS[$order->status];
    $bisaIsi = in_array($order->status, ['diminta', 'diproses'], true);
@endphp
<x-layouts.app :title="$judul.' '.$order->no_order">
    <a href="{{ route('penunjang.index', $jenis) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><x-icon name="arrow-left" class="size-4" /> {{ $judul }}</a>

    <div class="card mb-6 flex flex-wrap items-center gap-5 p-5">
        <div class="min-w-48 flex-1">
            <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-extrabold text-slate-800">{{ $p->nama }}</h1><x-badge :color="$sc">{{ $sl }}</x-badge>@if($order->cito)<x-badge color="rose">CITO</x-badge>@endif</div>
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                <span>RM <b class="font-mono text-slate-700">{{ $p->no_rm }}</b></span>
                <span>{{ $p->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ $p->umur }}</span>
                <span>{{ $k->penjamin->nama }}</span>
                <span>{{ $k->poli->nama }} · {{ $order->dokter?->nama }}</span>
                <span class="font-mono">{{ $order->no_order }}</span>
            </div>
            @if($k->diagnosas->isNotEmpty())<div class="mt-1 text-xs text-slate-500">Diagnosa: {{ $k->diagnosas->map(fn ($d) => $d->icd10->kode.' '.$d->icd10->nama)->implode('; ') }}</div>@endif
            @if($order->catatan_klinis)<div class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Catatan klinis: {{ $order->catatan_klinis }}</div>@endif
            @if($p->alergi_lengkap)<div class="mt-2 text-xs font-semibold text-rose-700">⚠ Alergi: {{ $p->alergi_lengkap }}</div>@endif
        </div>
        <div class="flex flex-wrap gap-2">
            @if($order->status === 'diminta')
                <form method="POST" action="{{ route('penunjang.proses', [$jenis, $order]) }}">@csrf @method('PATCH')
                    <button class="btn btn-secondary"><x-icon name="activity" class="size-4" /> {{ $jenis === 'lab' ? 'Sampel diambil' : 'Mulai pemeriksaan' }}</button></form>
            @endif
            @if($order->status === 'selesai')<a href="{{ route('penunjang.cetak', [$jenis, $order]) }}" target="_blank" class="btn btn-primary"><x-icon name="printer" class="size-4" /> Cetak hasil</a>@endif
        </div>
    </div>

    <form method="POST" action="{{ route('penunjang.hasil', [$jenis, $order]) }}" enctype="multipart/form-data" class="space-y-6">
        @csrf @method('PUT')
        <fieldset @disabled(! $bisaIsi) class="space-y-6">
        @error('items')<div class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">{{ $message }}</div>@enderror
        @foreach($order->items as $item)
            @php $hasil = $item->hasil ?? []; @endphp
            <div class="card">
                <div class="card-head"><div class="card-title">{{ $item->tindakan->nama }}</div><span class="font-mono text-xs text-slate-400">{{ $item->tindakan->kode }}</span></div>
                <div class="card-body space-y-4">
                    @if($jenis === 'lab' && $item->tindakan->parameters->isNotEmpty())
                        @php $tersimpan = collect($hasil['parameter'] ?? [])->keyBy('id'); @endphp
                        <div class="overflow-x-auto">
                            <table class="table">
                                <thead><tr><th>Parameter</th><th class="w-40">Hasil</th><th>Satuan</th><th>Nilai rujukan</th><th></th></tr></thead>
                                <tbody>
                                @foreach($item->tindakan->parameters as $par)
                                    @php $t = $tersimpan[$par->id] ?? null; $nilai = old("items.{$item->id}.parameter.{$par->id}.nilai", $t['nilai'] ?? ''); $flag = $t['flag'] ?? null; @endphp
                                    <tr x-data="{ v: @js($nilai), min: @js($par->rujukan_min), max: @js($par->rujukan_max),
                                                  get f() { const n = parseFloat(String(this.v).replace(',', '.')); if (isNaN(n)) return ''; if (this.max !== null && n > this.max) return 'H'; if (this.min !== null && n < this.min) return 'L'; return '' } }">
                                        <td class="font-semibold">{{ $par->nama }}</td>
                                        <td><input name="items[{{ $item->id }}][parameter][{{ $par->id }}][nilai]" x-model="v" class="input py-1.5" :class="f && 'text-rose-700 font-bold ring-rose-300'"></td>
                                        <td class="text-sm text-slate-500">{{ $par->satuan }}</td>
                                        <td class="text-sm text-slate-500">{{ $par->rujukan() }}</td>
                                        <td><span x-show="f" x-text="f" class="badge bg-rose-100 text-rose-700"></span></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @elseif($jenis === 'lab')
                        <x-field :name="'items['.$item->id.'][nilai]'" label="Hasil" :value="$hasil['nilai'] ?? ''" placeholder="Hasil pemeriksaan" hint="Tambahkan parameter & nilai rujukan di master tindakan agar hasil terstruktur dan otomatis ditandai H/L." />
                    @else
                        <x-field :name="'items['.$item->id.'][temuan]'" label="Temuan / uraian" type="textarea" rows="5" :value="$hasil['temuan'] ?? ''" />
                        <x-field :name="'items['.$item->id.'][kesan]'" label="Kesan" type="textarea" rows="2" :value="$hasil['kesan'] ?? ''" />
                    @endif
                    <div class="flex flex-wrap items-center gap-3">
                        @if($bisaIsi)
                            <label class="text-sm"><span class="label">Lampiran {{ $jenis === 'rad' ? 'gambar / ' : '' }}PDF (opsional)</span>
                                <input type="file" name="items[{{ $item->id }}][lampiran]" accept=".jpg,.jpeg,.png,.pdf" class="text-sm"></label>
                        @endif
                        @if($item->lampiran_path)<a href="{{ route('penunjang.lampiran', [$jenis, $order, $item]) }}" target="_blank" class="btn btn-ghost btn-sm"><x-icon name="file" class="size-4" /> Lihat lampiran</a>@endif
                        @error('items.'.$item->id.'.lampiran')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
        @endforeach

        <div class="card">
            <div class="card-body space-y-4">
                <x-field name="kesimpulan" label="Kesimpulan / catatan pemeriksa" type="textarea" rows="2" :value="$order->kesimpulan" />
                @if($bisaIsi)
                    <div class="flex flex-wrap justify-end gap-2">
                        <button name="aksi" value="simpan" class="btn btn-secondary">Simpan draf</button>
                        <button name="aksi" value="validasi" class="btn btn-primary" onclick="return confirm('Validasi hasil? Hasil akan dikunci atas nama Anda dan dapat dilihat dokter.')"><x-icon name="check" class="size-4" /> Simpan &amp; validasi</button>
                    </div>
                @else
                    <p class="text-sm text-slate-500">
                        @if($order->status === 'selesai')Divalidasi {{ $order->validator?->name }} · {{ $order->selesai_at?->translatedFormat('d M Y H:i') }}@else Dibatalkan: {{ $order->alasan_batal }}@endif
                    </p>
                @endif
            </div>
        </div>
        </fieldset>
    </form>

    @if($bisaIsi && ! $k->pembayaran)
        <form method="POST" action="{{ route('penunjang.batal', [$jenis, $order]) }}" class="card mt-6 flex flex-wrap items-end gap-3 p-4" onsubmit="return confirm('Batalkan order ini? Biayanya tidak akan ditagihkan.')">
            @csrf @method('PATCH')
            <div class="min-w-64 flex-1"><x-field name="alasan_batal" label="Batalkan order" placeholder="Alasan pembatalan, mis. pasien menolak / sampel tidak memadai" required /></div>
            <button class="btn btn-secondary text-rose-700">Batalkan order</button>
        </form>
    @endif
</x-layouts.app>
