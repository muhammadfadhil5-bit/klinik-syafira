<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? 'Booking' }} · {{ $outlet->nama }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased">
    <header class="bg-gradient-to-br from-brand-700 to-brand-900 px-4 pb-16 pt-6 text-white">
        <div class="mx-auto flex max-w-2xl items-center gap-3">
            @if($outlet->logo_path)
                <span class="grid size-11 place-items-center rounded-xl bg-white p-1"><x-logo-outlet :outlet="$outlet" class="size-full" /></span>
            @else
                <span class="grid size-11 place-items-center rounded-xl bg-white/15"><x-icon name="heart" class="size-6" /></span>
            @endif
            <div>
                <div class="text-lg font-extrabold">{{ $outlet->nama }}</div>
                <div class="text-xs text-brand-100">{{ $outlet->alamat }} @if($outlet->telepon)· {{ $outlet->telepon }}@endif</div>
            </div>
        </div>
    </header>
    <main class="mx-auto -mt-10 max-w-2xl px-4 pb-12">
        @if(session('success'))<div class="mb-4 rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-200">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm font-medium text-rose-800 ring-1 ring-rose-200">{{ session('error') }}</div>@endif
        {{ $slot }}
    </main>
</body>
</html>
