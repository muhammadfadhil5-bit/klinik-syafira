@props(['dari', 'sampai', 'jenis'])
<form class="card mb-6 flex flex-wrap items-end gap-3 p-4">
    <div><label class="label">Dari tanggal</label><input type="date" name="dari" value="{{ $dari->format('Y-m-d') }}" class="input"></div>
    <div><label class="label">Sampai tanggal</label><input type="date" name="sampai" value="{{ $sampai->format('Y-m-d') }}" class="input"></div>
    {{ $slot }}
    <button class="btn btn-primary">Tampilkan</button>
    <div class="ml-auto flex gap-2">
        <a href="{{ route('laporan.csv', ['jenis' => $jenis] + request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="size-4" /> Unduh CSV</a>
        <a href="{{ request()->fullUrlWithQuery(['cetak' => 1, 'page' => null]) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</a>
    </div>
</form>
@if(request()->boolean('cetak'))
    <script>window.addEventListener('load', () => window.print());</script>
@endif
