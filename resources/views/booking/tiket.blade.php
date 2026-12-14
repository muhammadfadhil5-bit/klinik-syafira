<x-booking-layout :outlet="$outlet" title="Bukti Booking">
    <div class="card overflow-hidden">
        <div class="bg-brand-50 p-6 text-center">
            <div class="text-xs font-semibold uppercase tracking-widest text-brand-700">Kode booking</div>
            <div class="mt-1 font-mono text-3xl font-black tracking-[0.2em] text-brand-900">{{ $k->kode_booking }}</div>
            <div class="mt-3"><x-status :k="$k" /></div>
        </div>
        <div class="grid grid-cols-2 gap-4 p-6 text-sm">
            <div><div class="text-xs text-slate-500">Nomor antrean</div><div class="text-2xl font-black">{{ $k->kode_antrian }}</div></div>
            <div><div class="text-xs text-slate-500">Tanggal</div><div class="font-bold">{{ $k->tanggal->translatedFormat('l, d F Y') }}</div></div>
            <div><div class="text-xs text-slate-500">Poli</div><div class="font-bold">{{ $k->poli->nama }}</div></div>
            <div><div class="text-xs text-slate-500">Dokter</div><div class="font-bold">{{ $k->dokter->nama }}</div>@if($k->jam_praktek)<div class="text-xs text-slate-500">Praktek {{ $k->jam_praktek }}</div>@endif</div>
            <div><div class="text-xs text-slate-500">Pasien</div><div class="font-bold">{{ $k->pasien->nama }}</div><div class="text-xs text-slate-500">RM {{ $k->pasien->no_rm }}</div></div>
            <div><div class="text-xs text-slate-500">Antrean sebelum Anda</div><div class="font-bold">{{ $sebelum }} orang</div></div>
        </div>
        @if($k->isBooking())
            <div class="border-t border-slate-100 bg-amber-50/60 p-4 text-sm text-amber-900">
                Tunjukkan kode booking ini di loket pendaftaran pada hari kunjungan untuk check-in. Booking yang tidak check-in pada hari tersebut otomatis batal.
            </div>
        @endif
    </div>

    @if($k->isBooking())
        <form method="POST" action="{{ route('booking.batal', $outlet->kode) }}" class="card mt-4" onsubmit="return confirm('Batalkan booking ini?')">
            @csrf
            <input type="hidden" name="kode_booking" value="{{ $k->kode_booking }}">
            <div class="card-body grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                <x-field name="tanggal_lahir" label="Batalkan booking — masukkan tanggal lahir pasien" type="date" />
                <button class="btn btn-secondary text-rose-600">Batalkan</button>
            </div>
            @error('kode_booking')<p class="error px-5 pb-4">{{ $message }}</p>@enderror
        </form>
    @endif
    <div class="mt-4 text-center"><a href="{{ route('booking.form', $outlet->kode) }}" class="text-sm font-semibold text-brand-700 hover:underline">← Booking lagi</a></div>
</x-booking-layout>
