<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? 'Booking' }} · {{ $outlet?->nama ?? 'Klinik Syafira' }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased">
    <header class="bg-gradient-to-br from-brand-700 to-brand-900 px-4 pb-16 pt-5 text-white">
        <div @class(['mx-auto', $lebar ? 'max-w-5xl' : 'max-w-2xl'])>
            <div class="flex items-center justify-between gap-3 text-sm font-semibold text-brand-100">
                <a href="{{ route('landing') }}" class="py-1 hover:text-white">← Beranda</a>
                @if($outlet)<a href="{{ route('booking.pilih') }}" class="rounded-full bg-white/10 px-3 py-1.5 hover:bg-white/20">Ganti cabang</a>@endif
            </div>
            <div class="mt-4 flex flex-col items-center gap-2 text-center">
                @if($outlet?->logo_path)
                    <span class="grid h-11 min-w-11 shrink-0 place-items-center rounded-xl bg-white p-1"><x-logo-outlet :outlet="$outlet" class="size-full" /></span>
                @else
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-white/15"><x-icon name="heart" class="size-6" /></span>
                @endif
                <div class="min-w-0">
                    <div class="text-lg font-extrabold leading-tight">{{ $outlet?->nama ?? 'Klinik Syafira' }}</div>
                    <div class="mt-0.5 text-xs text-brand-100">@if($outlet){{ $outlet->alamat }} @if($outlet->telepon)· {{ $outlet->telepon }}@endif @else Booking kunjungan tanpa membuat akun @endif</div>
                </div>
            </div>
            @if($outlet)
                <nav class="mx-auto mt-4 grid max-w-md grid-cols-2 gap-1 rounded-2xl bg-white/10 p-1 text-center text-sm font-bold" aria-label="Menu booking">
                    @foreach(['booking.form' => 'Booking', 'booking.cek.form' => 'Cek booking'] as $rute => $label)
                        <a href="{{ route($rute, $outlet->kode) }}" @class(['rounded-xl py-2.5', 'bg-white text-brand-800' => request()->routeIs($rute), 'text-white hover:bg-white/10' => ! request()->routeIs($rute)]) @if(request()->routeIs($rute)) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif
        </div>
    </header>
    <main @class(['mx-auto -mt-10 px-4 pb-12', $lebar ? 'max-w-5xl' : 'max-w-2xl'])>
        @if(session('success'))<div class="mb-4 rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-200">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm font-medium text-rose-800 ring-1 ring-rose-200">{{ session('error') }}</div>@endif
        {{ $slot }}
    </main>
</body>
</html>
