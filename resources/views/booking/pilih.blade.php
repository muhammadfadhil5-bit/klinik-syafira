<x-booking-layout :outlet="null" title="Pilih Cabang" :lebar="true">
    <div class="card p-4 shadow-xl shadow-slate-900/5 sm:p-8">
        <div class="sm:text-center">
            <h1 class="text-xl font-extrabold text-slate-900 sm:text-2xl">Mau berobat di cabang mana?</h1>
            <p class="mt-1 text-sm text-slate-500">Pilih cabang dulu, lalu isi formulir booking.</p>
        </div>
        <ul class="mt-5 grid gap-4 sm:mt-7 md:grid-cols-2">
            @forelse($cabang as $c)
                @php
                    $layanan = collect(['rawat_jalan' => 'Rawat jalan', 'gigi' => 'Gigi', 'igd' => 'IGD', 'rawat_inap' => 'Rawat inap', 'laboratorium' => 'Laboratorium'])->filter(fn ($label, $kode) => $c->punyaLayanan($kode));
                @endphp
                <li class="flex flex-col rounded-3xl bg-white p-5 ring-1 ring-slate-200 transition hover:shadow-lg hover:ring-2 hover:ring-brand-400">
                    <div class="flex items-start gap-3">
                        <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-brand-50 text-brand-700"><x-icon name="building" class="size-6" /></span>
                        <h2 class="self-center text-base font-extrabold leading-snug text-slate-900">{{ $c->nama }}</h2>
                    </div>
                    @if($layanan->isNotEmpty())
                        <div class="mt-4 flex flex-wrap gap-1.5">
                            @foreach($layanan as $label)<span class="badge bg-brand-50 text-brand-800">{{ $label }}</span>@endforeach
                        </div>
                    @endif
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-600">
                        @if($c->alamat)<li class="flex gap-3"><x-icon name="home" class="mt-0.5 size-4 shrink-0 text-brand-600" />{{ $c->alamat }}</li>@endif
                        @if($c->telepon)<li class="flex gap-3"><x-icon name="phone" class="mt-0.5 size-4 shrink-0 text-brand-600" />{{ $c->telepon }}</li>@endif
                        <li class="flex gap-3"><x-icon name="clock" class="mt-0.5 size-4 shrink-0 text-brand-600" />Buka {{ $c->setelan('jam_buka', '08:00') }}–{{ $c->setelan('jam_tutup', '21:00') }}</li>
                    </ul>
                    <div class="mt-auto pt-5">
                        <a href="{{ route('booking.form', $c->kode) }}" class="btn btn-primary w-full py-3">Booking di sini <x-icon name="chevron-right" class="size-4" /></a>
                        <a href="{{ route('booking.cek.form', $c->kode) }}" class="btn btn-secondary mt-2 w-full py-3">Cek booking saya</a>
                    </div>
                </li>
            @empty
                <li class="text-sm text-slate-500">Belum ada cabang yang menerima booking online.</li>
            @endforelse
        </ul>
    </div>
</x-booking-layout>
