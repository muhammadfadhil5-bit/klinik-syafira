{{-- Surat yang diserahkan kasir setelah tagihan lunas. $ringkas = tombol kecil untuk daftar lunas. --}}
@if($k->rujukan)
    <a href="{{ route('rujukan.cetak', $k->rujukan) }}" class="btn btn-secondary btn-sm"><x-icon name="printer" class="size-4" /> {{ $ringkas ? 'Rujukan' : 'Cetak Surat Rujukan' }}</a>
@endif
@if($k->mcu)
    @if($k->mcu->tervalidasi())
        <a href="{{ route('mcu.cetak', $k->mcu) }}" class="btn btn-secondary btn-sm"><x-icon name="printer" class="size-4" /> {{ $ringkas ? 'Hasil MCU' : 'Cetak Hasil MCU' }}</a>
    @else
        <span class="self-center text-xs font-semibold text-amber-700">Hasil MCU menunggu validasi</span>
    @endif
@endif
