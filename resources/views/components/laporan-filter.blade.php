@props(['dari', 'sampai', 'jenis'])
<form class="card mb-6 flex flex-wrap items-end gap-3 p-4">
    <div><label class="label">Dari tanggal</label><input type="date" name="dari" value="{{ $dari->format('Y-m-d') }}" class="input"></div>
    <div><label class="label">Sampai tanggal</label><input type="date" name="sampai" value="{{ $sampai->format('Y-m-d') }}" class="input"></div>
    {{ $slot }}
    <button class="btn btn-primary">Tampilkan</button>
    <div class="ml-auto flex gap-2">
        <a href="{{ route('laporan.csv', ['jenis' => $jenis] + request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="size-4" /> Unduh CSV</a>
        <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</button>
    </div>
</form>
