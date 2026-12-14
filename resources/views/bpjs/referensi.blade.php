<x-layouts.app title="Referensi BPJS">
    <x-page-header title="Referensi & Pemetaan BPJS" subtitle="Cocokkan poli dan dokter klinik dengan kode di PCare.">
        <x-slot:actions><a href="{{ route('bpjs.index') }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4" /> Bridging BPJS</a></x-slot:actions>
    </x-page-header>
    @if($err)<div class="mb-6 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">Gagal mengambil referensi dari PCare: {{ $err }} — kode tetap dapat diisi manual.</div>@endif
    @if($client->simulasi())<div class="mb-6 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">Mode simulasi: daftar referensi di bawah adalah contoh, bukan data resmi BPJS.</div>@endif

    <form method="POST" class="grid gap-6 xl:grid-cols-2">
        @csrf @method('PUT')
        <div class="card">
            <div class="card-head"><div class="card-title">Poli</div></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Poli klinik</th><th>Poli PCare</th></tr></thead>
                <tbody>
                @foreach($polis as $p)
                    <tr>
                        <td class="font-semibold">{{ $p->nama }}</td>
                        <td>
                            @if($refPoli)
                                <select name="poli[{{ $p->id }}]" class="input py-1.5"><option value="">— tidak dipetakan —</option>@foreach($refPoli as $r)<option value="{{ $r['kdPoli'] }}" @selected($p->kd_poli_bpjs === $r['kdPoli'])>{{ $r['kdPoli'] }} · {{ $r['nmPoli'] }}</option>@endforeach</select>
                            @else
                                <input name="poli[{{ $p->id }}]" value="{{ $p->kd_poli_bpjs }}" class="input py-1.5" placeholder="Kode poli">
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
        <div class="card">
            <div class="card-head"><div class="card-title">Dokter</div></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Dokter klinik</th><th>Dokter PCare</th></tr></thead>
                <tbody>
                @foreach($dokters as $d)
                    <tr>
                        <td><div class="font-semibold">{{ $d->nama }}</div><div class="text-xs text-slate-400">{{ $d->poli->nama }}</div></td>
                        <td>
                            @if($refDokter)
                                <select name="dokter[{{ $d->id }}]" class="input py-1.5"><option value="">— tidak dipetakan —</option>@foreach($refDokter as $r)<option value="{{ $r['kdDokter'] }}" @selected($d->kd_dokter_bpjs === (string) $r['kdDokter'])>{{ $r['kdDokter'] }} · {{ $r['nmDokter'] }}</option>@endforeach</select>
                            @else
                                <input name="dokter[{{ $d->id }}]" value="{{ $d->kd_dokter_bpjs }}" class="input py-1.5" placeholder="Kode dokter">
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
        <div class="xl:col-span-2 flex justify-end"><button class="btn btn-primary">Simpan Pemetaan</button></div>
    </form>
</x-layouts.app>
