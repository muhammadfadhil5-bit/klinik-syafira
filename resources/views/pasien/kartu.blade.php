<x-layouts.print title="Kartu Pasien {{ $pasien->no_rm }}">
    <div class="flex justify-center p-8">
        <div class="relative h-[54mm] w-[86mm] overflow-hidden rounded-2xl bg-gradient-to-br from-brand-600 to-brand-900 p-5 text-white shadow-xl print:shadow-none" style="-webkit-print-color-adjust: exact; print-color-adjust: exact;">
            <div class="absolute -right-10 -top-10 size-40 rounded-full bg-white/10"></div>
            <div class="relative flex items-center gap-2 text-xs font-bold">@if(\App\Models\Outlet::aktif()->logo_path)<span class="grid h-6 min-w-6 place-items-center rounded-md bg-white p-0.5"><x-logo-outlet class="size-full" /></span>@else<x-icon name="heart" class="size-4 text-amber-300" />@endif {{ \App\Models\Outlet::aktif()->nama }}</div>
            <div class="relative mt-1 text-[9px] uppercase tracking-[0.2em] text-brand-100">Kartu Berobat Pasien</div>
            <div class="relative mt-4 font-mono text-2xl font-extrabold tracking-widest">{{ $pasien->no_rm }}</div>
            <div class="relative mt-1 text-sm font-bold">{{ $pasien->nama }}</div>
            <div class="relative text-[10px] text-brand-100">{{ $pasien->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }} · {{ $pasien->tanggal_lahir?->format('d/m/Y') ?? 'Tgl lahir belum diisi' }}</div>
            <div class="absolute bottom-3 right-4 text-[8px] text-brand-200">Bawa kartu ini setiap berobat</div>
        </div>
    </div>
</x-layouts.print>
