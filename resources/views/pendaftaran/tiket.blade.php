<x-layouts.print title="Tiket {{ $kunjungan->kode_antrian }}" :autoprint="true">
    <div class="mx-auto my-6 w-[72mm] bg-white p-5 text-center font-mono text-slate-900 shadow print:my-0 print:shadow-none">
        <div class="font-sans text-sm font-extrabold">{{ \App\Models\Outlet::aktif()->nama }}</div>
        <div class="text-[10px]">{{ \App\Models\Outlet::aktif()->alamat }}</div>
        <div class="my-3 border-t border-dashed border-slate-400"></div>
        <div class="text-xs uppercase tracking-widest">Nomor Antrean</div>
        <div class="my-1 font-sans text-6xl font-black tracking-tight">{{ $kunjungan->kode_antrian }}</div>
        <div class="font-sans text-base font-bold">{{ $kunjungan->poli->nama }}</div>
        <div class="text-xs">{{ $kunjungan->dokter->nama }}</div>
        <div class="my-3 border-t border-dashed border-slate-400"></div>
        <div class="space-y-0.5 text-left text-[11px]">
            <div class="flex justify-between"><span>No. RM</span><b>{{ $kunjungan->pasien->no_rm }}</b></div>
            <div class="flex justify-between gap-2"><span>Nama</span><b class="truncate">{{ $kunjungan->pasien->nama }}</b></div>
            <div class="flex justify-between"><span>Tanggal</span><b>{{ $kunjungan->created_at->format('d/m/Y H:i') }}</b></div>
            <div class="flex justify-between"><span>Antrean sebelum</span><b>{{ $sebelum }} orang</b></div>
        </div>
        <div class="my-3 border-t border-dashed border-slate-400"></div>
        <div class="text-[10px]">Mohon menunggu hingga nomor Anda dipanggil.<br>Semoga lekas sembuh.</div>
    </div>
</x-layouts.print>
