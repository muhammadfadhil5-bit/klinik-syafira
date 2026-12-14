<x-layouts.print :title="'Surat tugas ambulans '.$t->no_tugas">
    <div class="mx-auto my-6 max-w-3xl bg-white p-10 text-sm shadow print:my-0 print:p-0 print:shadow-none">
        <div class="flex items-start justify-between border-b-2 border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <x-logo-outlet class="size-12" />
                <div>
                    <div class="text-lg font-extrabold">{{ $klinik['nama'] }}</div>
                    <div class="text-xs text-slate-600">{{ $klinik['alamat'] }} @if($klinik['telepon'])· Telp. {{ $klinik['telepon'] }}@endif</div>
                </div>
            </div>
            <div class="text-right text-xs"><div class="font-mono font-bold">{{ $t->no_tugas }}</div>@if($t->darurat)<div class="font-bold text-rose-700">DARURAT</div>@endif</div>
        </div>
        <h1 class="mt-5 text-center text-base font-extrabold uppercase tracking-wider">Surat Tugas & Catatan Perjalanan Ambulans</h1>

        <table class="mt-5 w-full text-xs">
            <tbody class="divide-y divide-slate-100 align-top">
                <tr><td class="w-44 py-1 text-slate-500">Jenis layanan</td><td>{{ \App\Models\AmbulansTugas::JENIS[$t->jenis] }}</td></tr>
                <tr><td class="py-1 text-slate-500">Pasien</td><td><b>{{ $t->pasien->nama }}</b> · RM {{ $t->pasien->no_rm }} · {{ $t->pasien->jenis_kelamin }} / {{ $t->pasien->umur }}</td></tr>
                <tr><td class="py-1 text-slate-500">Pemohon</td><td>{{ $t->pemohon ?? '—' }} @if($t->telepon)({{ $t->telepon }})@endif</td></tr>
                <tr><td class="py-1 text-slate-500">Alamat jemput</td><td>{{ $t->alamat_jemput }}</td></tr>
                <tr><td class="py-1 text-slate-500">Tujuan</td><td>{{ $t->tujuan }}</td></tr>
                <tr><td class="py-1 text-slate-500">Kondisi pasien</td><td>{{ $t->kondisi ?? '—' }}</td></tr>
                <tr><td class="py-1 text-slate-500">Armada</td><td>{{ $t->ambulans?->label() ?? '—' }}</td></tr>
                <tr><td class="py-1 text-slate-500">Sopir / pendamping</td><td>{{ $t->sopir ?? '—' }} / {{ $t->pendamping?->name ?? '—' }}</td></tr>
                <tr><td class="py-1 text-slate-500">Waktu</td><td>Panggilan {{ $t->diminta_at->format('d/m/Y H:i') }} · berangkat {{ $t->berangkat_at?->format('H:i') ?? '—' }} · tiba {{ $t->tiba_at?->format('H:i') ?? '—' }} · selesai {{ $t->selesai_at?->format('H:i') ?? '—' }}</td></tr>
                <tr><td class="py-1 text-slate-500">Odometer</td><td>{{ $t->km_awal ?? '……' }} → {{ $t->km_akhir ?? '……' }} km @if($t->jarak() !== null)({{ $t->jarak() }} km)@endif</td></tr>
                @if($t->catatan)<tr><td class="py-1 text-slate-500">Catatan</td><td>{{ $t->catatan }}</td></tr>@endif
            </tbody>
        </table>

        @if($t->kunjungan)
            <table class="mt-5 w-full text-xs">
                <thead><tr class="border-b-2 border-slate-800 text-left"><th class="py-1.5">Biaya</th><th class="text-center">Qty</th><th class="text-right">Jumlah (Rp)</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($t->kunjungan->tindakans as $r)
                    <tr><td class="py-1">{{ $r->tindakan->nama }}</td><td class="text-center">{{ $r->qty }}</td><td class="text-right">{{ number_format($r->subtotal, 0, ',', '.') }}</td></tr>
                @endforeach
                <tr class="font-bold"><td class="py-1">Total</td><td></td><td class="text-right">{{ number_format($t->kunjungan->tindakans->sum('subtotal'), 0, ',', '.') }}</td></tr>
                </tbody>
            </table>
        @endif

        <div class="mt-12 grid grid-cols-3 text-center text-xs">
            <div><div>Petugas</div><div class="mt-14 font-bold underline">&nbsp;</div></div>
            <div><div>Sopir</div><div class="mt-14 font-bold underline">{{ $t->sopir }}</div></div>
            <div><div>Penerima / keluarga</div><div class="mt-14 font-bold underline">&nbsp;</div></div>
        </div>
    </div>
</x-layouts.print>
