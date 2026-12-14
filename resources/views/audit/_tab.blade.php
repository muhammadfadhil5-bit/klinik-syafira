@php $q = request()->only(['dari', 'sampai', 'outlet_id']); @endphp
<div class="mb-4 flex gap-1 overflow-x-auto rounded-2xl bg-white p-1.5 ring-1 ring-slate-200/70 no-print">
    @foreach(['audit.index' => 'Ringkasan', 'audit.pengecualian' => 'Pengecualian transaksi', 'audit.kepatuhan' => 'Kepatuhan rekam medis', 'audit.aktivitas' => 'Log aktivitas'] as $r => $l)
        <a href="{{ route($r, $q) }}" @class(['whitespace-nowrap rounded-xl px-4 py-2 text-sm font-semibold', 'bg-brand-600 text-white shadow' => request()->routeIs($r), 'text-slate-600 hover:bg-slate-100' => ! request()->routeIs($r)])>{{ $l }}</a>
    @endforeach
</div>
