@props(['dari' => null, 'sampai' => null, 'per' => null, 'label' => null, 'konsolidasi' => true])
<form class="card mb-6 flex flex-wrap items-end gap-3 p-4 no-print">
    @if($per)
        <div><label class="label">Per tanggal</label><input type="date" name="per" value="{{ $per->format('Y-m-d') }}" class="input"></div>
    @elseif($dari)
        <div><label class="label">Dari</label><input type="date" name="dari" value="{{ $dari->format('Y-m-d') }}" class="input"></div>
        <div><label class="label">Sampai</label><input type="date" name="sampai" value="{{ $sampai->format('Y-m-d') }}" class="input"></div>
    @endif
    {{ $slot }}
    @if($konsolidasi && auth()->user()->bisaKonsolidasi())
        <div><label class="label">Lingkup</label>
            <select name="outlet" class="input w-auto">
                <option value="">Outlet aktif ({{ \App\Models\Outlet::aktif()->kode }})</option>
                <option value="semua" @selected(\App\Http\Controllers\Erp\ErpController::konsolidasi(request()))>Konsolidasi semua outlet</option>
            </select></div>
    @endif
    <button class="btn btn-primary">Tampilkan</button>
    <div class="ml-auto flex items-center gap-3">
        @if($label)<span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{ $label }}</span>@endif
        <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</button>
    </div>
</form>
