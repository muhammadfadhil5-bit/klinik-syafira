{{-- Ditampilkan hanya bila stok obat resep tidak mencukupi. --}}
@php($pilihan = $item->obat->pengganti((int) $item->qty))
<div class="flex flex-wrap items-center gap-2 text-xs text-amber-800">
    <span class="font-semibold">Stok {{ $item->obat->nama }} tinggal {{ $item->obat->stok }}.</span>
    @if($pilihan->isNotEmpty())
        <form method="POST" action="{{ route('kasir.ganti-obat', [$kunjungan, $item->id]) }}" class="flex flex-wrap items-center gap-2">
            @csrf
            <select name="obat_id" class="input w-auto py-1 text-xs" required>
                @foreach($pilihan as $p)
                    <option value="{{ $p->id }}">{{ $p->nama }} (stok {{ $p->stok }})</option>
                @endforeach
            </select>
            <button class="btn btn-secondary btn-sm">Ganti</button>
        </form>
    @else
        <span>Belum ada pengganti: merek dengan kandungan, dosis, dan bentuk sama tidak tersedia, atau datanya belum diisi.</span>
    @endif
</div>
@error('ganti')<p class="error">{{ $message }}</p>@enderror
