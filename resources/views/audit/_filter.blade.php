<x-erp.filter :dari="$dari" :sampai="$sampai" :konsolidasi="false">
    <div><label class="label">Outlet</label>
        <select name="outlet_id" class="input w-auto">
            <option value="">Semua outlet</option>
            @foreach($outlets as $o)<option value="{{ $o->id }}" @selected(request('outlet_id') == $o->id)>{{ $o->kode }} — {{ $o->nama }}</option>@endforeach
        </select></div>
    {{ $slot ?? '' }}
</x-erp.filter>
